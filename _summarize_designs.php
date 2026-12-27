<?php
$data = json_decode(file_get_contents('_design_extract.json'), true);
foreach ($data['pages'] as $rel => $p) {
  $area = $p['body']['data-area'] ?? (str_starts_with($rel, 'admin/') ? 'admin' : 'subscriber');
  $page = $p['body']['data-page'] ?? '-';
  $forms = count($p['forms']);
  $tables = count($p['tables']);
  $modals = count(array_filter($p['modals'], fn($m) => $m['id']));
  $tabs = count($p['tabs']);
  $pre = isset($p['devnotes_pre'][0]) ? preg_replace('/\s+/', ' ', substr($p['devnotes_pre'][0], 0, 280)) : '';
  echo "=== $rel ===\n";
  echo "title: {$p['title']}\n";
  echo "area/page: $area / $page\n";
  echo "h1: " . implode(' | ', $p['h1']) . "\n";
  echo "forms:$forms tables:$tables modals:$modals tabs:$tabs buttons:{$p['buttons_count']}\n";
  echo "searches: " . json_encode($p['searches'], JSON_UNESCAPED_UNICODE) . "\n";
  foreach ($p['tables'] as $i => $t) {
    echo "table$i cols: [" . implode(' | ', $t['columns']) . "] rows={$t['body_rows']}\n";
  }
  foreach ($p['forms'] as $i => $f) {
    $fl = [];
    foreach ($f['fields'] as $ff) {
      $req = $ff['required'] ? '*' : '';
      $lab = $ff['label'] ?: ($ff['id'] ?: $ff['placeholder'] ?: $ff['type']);
      $fl[] = "$lab($ff[type])$req";
    }
    echo "form$i id={$f['id']} ok={$f['data_ok']} fields: " . implode(', ', $fl) . "\n";
  }
  $modalIds = array_values(array_filter(array_map(fn($m) => $m['id'] ? $m['id'].':'.$m['title'] : null, $p['modals'])));
  if ($modalIds) echo "modals: " . implode(' || ', $modalIds) . "\n";
  if ($p['tabs']) echo "tabs: " . implode(', ', array_map(fn($t) => $t['id'].':'.$t['text'], $p['tabs'])) . "\n";
  echo "links: " . implode(', ', $p['html_links']) . "\n";
  echo "api: $pre\n\n";
}
