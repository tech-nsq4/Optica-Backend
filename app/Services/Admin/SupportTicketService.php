<?php

namespace App\Services\Admin;

use App\Enums\Admin\SupportMessageAuthorType;
use App\Enums\Admin\SupportTicketPriority;
use App\Enums\Admin\SupportTicketStatus;
use App\Models\Admin\Admin;
use App\Models\Admin\PlatformAuditLog;
use App\Models\Admin\SupportMessage;
use App\Models\Admin\SupportTicket;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SupportTicketService
{
    /**
     * @param  array{
     *     status?: string|null,
     *     priority?: string|null,
     *     q?: string|null,
     *     assignee_id?: int|null,
     *     per_page?: int|null
     * }  $filters
     * @return array{
     *     paginator: LengthAwarePaginator<int, SupportTicket>,
     *     counts: array{open: int, waiting_shop: int, closed: int}
     * }
     */
    public function list(array $filters = []): array
    {
        $query = SupportTicket::query()
            ->with(['subscriber', 'requester', 'assignee'])
            ->orderByRaw("CASE status WHEN 'open' THEN 0 WHEN 'waiting_shop' THEN 1 ELSE 2 END")
            ->orderByRaw("CASE priority WHEN 'urgent' THEN 0 WHEN 'normal' THEN 1 ELSE 2 END")
            ->orderByDesc('last_message_at')
            ->orderByDesc('id');

        $this->applyFilters($query, $filters);

        /** @var LengthAwarePaginator<int, SupportTicket> $paginator */
        $paginator = $query->paginate((int) ($filters['per_page'] ?? 25));

        return [
            'paginator' => $paginator,
            'counts' => $this->statusCounts($filters),
        ];
    }

    public function find(SupportTicket $ticket): SupportTicket
    {
        return $ticket->load([
            'subscriber',
            'requester',
            'assignee',
            'closedByAdmin',
            'messages.authorUser',
            'messages.authorAdmin',
        ]);
    }

    /**
     * Open a ticket from a shop user (Help button). Useful for tests and future subscriber API.
     *
     * @param  array{
     *     subject: string,
     *     body: string,
     *     priority?: string|null,
     *     context?: array<string, mixed>|null,
     *     attachments?: list<mixed>|null
     * }  $data
     */
    public function open(User $user, array $data): SupportTicket
    {
        $subscriberId = (int) $user->subscriber_id;

        if ($subscriberId < 1) {
            throw ValidationException::withMessages([
                'subscriber' => ['Subscriber context is missing.'],
            ]);
        }

        return DB::transaction(function () use ($user, $subscriberId, $data): SupportTicket {
            $ticket = SupportTicket::query()->create([
                'number' => $this->nextNumber(),
                'subscriber_id' => $subscriberId,
                'user_id' => $user->id,
                'subject' => trim((string) $data['subject']),
                'priority' => SupportTicketPriority::tryFrom((string) ($data['priority'] ?? SupportTicketPriority::Normal->value))
                    ?? SupportTicketPriority::Normal,
                'status' => SupportTicketStatus::Open,
                'context' => $data['context'] ?? null,
                'last_message_at' => now(),
            ]);

            SupportMessage::query()->create([
                'ticket_id' => $ticket->id,
                'author_type' => SupportMessageAuthorType::TenantUser,
                'author_user_id' => $user->id,
                'author_admin_id' => null,
                'body' => trim((string) $data['body']),
                'attachments' => $data['attachments'] ?? null,
            ]);

            return $this->find($ticket);
        });
    }

    /**
     * @param  array{body: string, attachments?: list<mixed>|null}  $data
     */
    public function reply(
        Admin $admin,
        SupportTicket $ticket,
        array $data,
        ?string $ipAddress = null,
        ?string $userAgent = null,
    ): SupportTicket {
        if ($ticket->status === SupportTicketStatus::Closed) {
            throw ValidationException::withMessages([
                'ticket' => ['Closed tickets cannot receive replies.'],
            ]);
        }

        return DB::transaction(function () use ($admin, $ticket, $data, $ipAddress, $userAgent): SupportTicket {
            /** @var SupportTicket $locked */
            $locked = SupportTicket::query()->whereKey($ticket->id)->lockForUpdate()->firstOrFail();

            SupportMessage::query()->create([
                'ticket_id' => $locked->id,
                'author_type' => SupportMessageAuthorType::PlatformUser,
                'author_user_id' => null,
                'author_admin_id' => $admin->id,
                'body' => trim((string) $data['body']),
                'attachments' => $data['attachments'] ?? null,
            ]);

            $locked->forceFill([
                'status' => SupportTicketStatus::WaitingShop,
                'last_message_at' => now(),
                'first_response_at' => $locked->first_response_at ?? now(),
                'assignee_id' => $locked->assignee_id ?? $admin->id,
            ])->save();

            $this->audit($admin, 'admin.support.replied', $ipAddress, $userAgent, [
                'ticket_id' => $locked->id,
                'number' => $locked->number,
            ]);

            return $this->find($locked);
        });
    }

    /**
     * @param  array{assignee_id: int|null}  $data
     */
    public function assign(
        Admin $admin,
        SupportTicket $ticket,
        array $data,
        ?string $ipAddress = null,
        ?string $userAgent = null,
    ): SupportTicket {
        if ($ticket->status === SupportTicketStatus::Closed) {
            throw ValidationException::withMessages([
                'ticket' => ['Closed tickets cannot be assigned.'],
            ]);
        }

        $assigneeId = $data['assignee_id'] ?? null;

        if ($assigneeId !== null) {
            $assignee = Admin::query()
                ->whereKey((int) $assigneeId)
                ->where('is_active', true)
                ->first();

            if ($assignee === null) {
                throw ValidationException::withMessages([
                    'assignee_id' => ['The selected assignee is invalid.'],
                ]);
            }

            $assigneeId = $assignee->id;
        }

        $ticket->forceFill(['assignee_id' => $assigneeId])->save();

        $this->audit($admin, 'admin.support.assigned', $ipAddress, $userAgent, [
            'ticket_id' => $ticket->id,
            'number' => $ticket->number,
            'assignee_id' => $assigneeId,
        ]);

        return $this->find($ticket);
    }

    /**
     * @param  array{note?: string|null}  $data
     */
    public function close(
        Admin $admin,
        SupportTicket $ticket,
        array $data = [],
        ?string $ipAddress = null,
        ?string $userAgent = null,
    ): SupportTicket {
        if ($ticket->status === SupportTicketStatus::Closed) {
            return $this->find($ticket);
        }

        return DB::transaction(function () use ($admin, $ticket, $data, $ipAddress, $userAgent): SupportTicket {
            /** @var SupportTicket $locked */
            $locked = SupportTicket::query()->whereKey($ticket->id)->lockForUpdate()->firstOrFail();

            if (filled($data['note'] ?? null)) {
                SupportMessage::query()->create([
                    'ticket_id' => $locked->id,
                    'author_type' => SupportMessageAuthorType::PlatformUser,
                    'author_user_id' => null,
                    'author_admin_id' => $admin->id,
                    'body' => trim((string) $data['note']),
                    'attachments' => null,
                ]);
                $locked->last_message_at = now();
            }

            $locked->forceFill([
                'status' => SupportTicketStatus::Closed,
                'closed_at' => now(),
                'closed_by_admin_id' => $admin->id,
            ])->save();

            $this->audit($admin, 'admin.support.closed', $ipAddress, $userAgent, [
                'ticket_id' => $locked->id,
                'number' => $locked->number,
            ]);

            return $this->find($locked);
        });
    }

    /**
     * @param  Builder<SupportTicket>  $query
     * @param  array{
     *     status?: string|null,
     *     priority?: string|null,
     *     q?: string|null,
     *     assignee_id?: int|null
     * }  $filters
     */
    private function applyFilters(Builder $query, array $filters): void
    {
        if (filled($filters['status'] ?? null)) {
            $query->where('status', (string) $filters['status']);
        }

        if (filled($filters['priority'] ?? null)) {
            $query->where('priority', (string) $filters['priority']);
        }

        if (filled($filters['assignee_id'] ?? null)) {
            $query->where('assignee_id', (int) $filters['assignee_id']);
        }

        if (filled($filters['q'] ?? null)) {
            $q = trim((string) $filters['q']);
            $query->where(function (Builder $builder) use ($q): void {
                $builder->where('subject', 'like', '%'.$q.'%')
                    ->orWhere('number', $q)
                    ->orWhereHas('subscriber', function (Builder $subscriber) use ($q): void {
                        $subscriber->where('name', 'like', '%'.$q.'%')
                            ->orWhere('slug', 'like', '%'.$q.'%');
                    });
            });
        }
    }

    /**
     * @param  array{priority?: string|null, q?: string|null, assignee_id?: int|null}  $filters
     * @return array{open: int, waiting_shop: int, closed: int}
     */
    private function statusCounts(array $filters): array
    {
        $base = SupportTicket::query();
        $this->applyFilters($base, array_diff_key($filters, ['status' => true]));

        $rows = (clone $base)
            ->selectRaw('status, COUNT(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status');

        return [
            'open' => (int) ($rows[SupportTicketStatus::Open->value] ?? 0),
            'waiting_shop' => (int) ($rows[SupportTicketStatus::WaitingShop->value] ?? 0),
            'closed' => (int) ($rows[SupportTicketStatus::Closed->value] ?? 0),
        ];
    }

    private function nextNumber(): int
    {
        $max = (int) SupportTicket::query()->max('number');

        return max($max + 1, 2000);
    }

    /**
     * @param  array<string, mixed>|null  $meta
     */
    private function audit(
        Admin $admin,
        string $action,
        ?string $ipAddress = null,
        ?string $userAgent = null,
        ?array $meta = null,
    ): void {
        PlatformAuditLog::query()->create([
            'admin_id' => $admin->id,
            'action' => $action,
            'ip_address' => $ipAddress,
            'user_agent' => $userAgent,
            'meta' => $meta,
            'created_at' => now(),
        ]);
    }
}
