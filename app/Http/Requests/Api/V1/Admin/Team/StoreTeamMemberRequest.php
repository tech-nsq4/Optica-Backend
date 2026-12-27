<?php

namespace App\Http\Requests\Api\V1\Admin\Team;

use App\Enums\Admin\AdminRole;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class StoreTeamMemberRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $domains = config('platform.admin_email_domains', ['nasaq.sa']);

        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'required',
                'email',
                'max:255',
                'unique:admins,email',
                function (string $attribute, mixed $value, \Closure $fail) use ($domains): void {
                    $email = Str::lower((string) $value);
                    $allowed = false;

                    foreach ($domains as $domain) {
                        if (str_ends_with($email, '@'.Str::lower((string) $domain))) {
                            $allowed = true;
                            break;
                        }
                    }

                    if (! $allowed) {
                        $fail('The email must use an approved work domain.');
                    }
                },
            ],
            'role' => [
                'required',
                Rule::enum(AdminRole::class)->only(AdminRole::assignable()),
            ],
        ];
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('email')) {
            $this->merge([
                'email' => Str::lower(trim((string) $this->input('email'))),
            ]);
        }
    }
}
