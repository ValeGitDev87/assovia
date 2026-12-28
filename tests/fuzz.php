<?php
// Collaudo dei campi: apre ogni modulo, lo rimanda cambiando un campo alla volta con valori difficili,
// e segnala le risposte 5xx o con errori PHP. Uso: php fuzz.php <cartella cookie> <id evento> <id news> <id socio> <id unità>
[, $jar, $event, $news, $member, $unit] = $argv;
const B = 'http://127.0.0.1:8765';

function http(string $session, string $method, string $path, array|string|null $body = null, bool $multipart = false): array
{
    global $jar;
    $ch = curl_init(B . $path);
    $file = "$jar/$session";
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEFILE => $file, CURLOPT_COOKIEJAR => $file, CURLOPT_HEADER => false, CURLOPT_TIMEOUT => 30]);
    if ($method === 'POST') {
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $multipart ? $body : (is_string($body) ? $body : http_build_query($body)));
    }
    $out = (string) curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    return [$code, $out];
}

/** I moduli POST della pagina: action => [campi], dove ogni campo è [nome, tipo, valore]. */
function forms(string $html): array
{
    $doc = new DOMDocument();
    @$doc->loadHTML('<?xml encoding="utf-8">' . $html);
    $result = [];
    foreach ($doc->getElementsByTagName('form') as $form) {
        if (strtolower($form->getAttribute('method')) !== 'post') continue;
        $fields = [];
        $xp = new DOMXPath($doc);
        foreach ($xp->query('.//input|.//select|.//textarea', $form) as $el) {
            $name = $el->getAttribute('name');
            if ($name === '') continue;
            $tag = $el->nodeName;
            $type = $tag === 'input' ? strtolower($el->getAttribute('type') ?: 'text') : $tag;
            if (in_array($type, ['submit', 'button'], true)) continue;
            if (in_array($type, ['checkbox', 'radio'], true) && !$el->hasAttribute('checked')) {
                $fields[] = [$name, $type, null, $el->getAttribute('value')];
                continue;
            }
            $value = $el->getAttribute('value');
            if ($tag === 'textarea') $value = $el->textContent;
            if ($tag === 'select') {
                $value = '';
                foreach ($xp->query('.//option', $el) as $opt) {
                    $v = $opt->hasAttribute('value') ? $opt->getAttribute('value') : $opt->textContent;
                    if ($opt->hasAttribute('selected')) { $value = $v; break; }
                    if ($value === '' && $v !== '') $value = $v;
                }
            }
            $fields[] = [$name, $type, $value, $el->getAttribute('value')];
        }
        $button = null;
        foreach ($xp->query('.//button[@name]', $form) as $btn) { $button = [$btn->getAttribute('name'), $btn->getAttribute('value')]; break; }
        $result[] = ['action' => $form->getAttribute('action'), 'fields' => $fields, 'button' => $button];
    }
    return $result;
}

function payload(array $form, ?string $target = null, mixed $replacement = null, array $defaults = []): array
{
    static $n = 0;
    $n++;
    $pairs = [];
    foreach ($form['fields'] as [$name, $type, $value, $raw]) {
        if ($type === 'file') continue;
        if ($name !== $target && array_key_exists($name, $defaults)) { $pairs[] = [$name, str_replace('{n}', (string) $n, $defaults[$name])]; continue; }
        if ($name === $target) {
            if (is_array($replacement)) { $pairs[] = [$name . '[]', $replacement[0]]; continue; }
            $pairs[] = [$name, $replacement];
            continue;
        }
        if ($value === null) {
            // casella non spuntata: la spuntiamo se è "privacy" o simili obbligatorie
            if (preg_match('/privacy|consenso|conferma/i', $name)) $pairs[] = [$name, $raw ?: '1'];
            continue;
        }
        $pairs[] = [$name, $value];
    }
    if ($form['button']) $pairs[] = $form['button'];
    return $pairs;
}

function encode(array $pairs): string
{
    return implode('&', array_map(static fn($p) => rawurlencode($p[0]) . '=' . rawurlencode((string) $p[1]), $pairs));
}

$nasty = [
    'lungo' => str_repeat('Àbç', 1500),
    'emoji' => 'Prova 😀 ñ ü',
    'apici' => "O'Brien \"x\" <b>&; --",
    'spazi' => "   ",
    'negativo' => '-1',
    'enorme' => '99999999999999999999',
    'data-falsa' => '2021-02-30',
    'data-ita' => '31/12/2020',
    'testo' => 'abc',
    'zero' => '0',
    'array' => ['x'],
    'a-capo' => "riga1\r\nriga2\ttab",
    'null-byte' => "a\0b",
];

// [sessione, pagina, filtro sull'action (regex), campi da non toccare]
$targets = [
    ['a', '/soci/nuovo', '#^/soci/nuovo$#', ['last_name' => 'Rossi', 'first_name' => 'Mario', 'privacy_consent' => '1', 'email' => 'fuzz{n}@fuzz.test']],
    ['a', "/soci/$member/modifica", '#/modifica$#'],
    ['a', "/soci/$member", '#/(stato|pagato)$#'],
    ['n', '/soci/nuovo', '#^/soci/nuovo$#', ['last_name' => 'Rossi', 'first_name' => 'Mario', 'privacy_consent' => '1', 'email' => 'fuzz{n}@fuzz.test']],
    ['a', '/news/nuova', '#^/news/nuova$#', ['title' => 'Titolo', 'body' => 'Testo']],
    ['a', "/news/$news/modifica", '#/modifica$#'],
    ['a', '/eventi/nuovo', '#^/eventi/nuovo$#', ['title' => 'Titolo', 'description' => 'Testo', 'starts_local' => date('Y-m-d', strtotime('+10 days')) . 'T10:00']],
    ['a', "/eventi/$event/modifica", '#/modifica$#'],
    ['a', "/eventi/$event", '#/annulla$#'],
    ['a', '/configurazione/associazione', '#^/configurazione/associazione$#'],
    ['a', '/configurazione/unita', '#/unita/(aggiungi|\d+/modifica)$#', ['unit_name' => 'Fz{n}']],
    ['a', '/configurazione/soci', '#/configurazione/soci(/campi)?$#', ['field_label' => 'Campo{n}']],
    ['a', '/configurazione/approvazione', '#approvazione$#'],
    ['a', '/configurazione/moduli', '#moduli$#'],
    ['a', '/impostazioni/amministratori', '#^/impostazioni/amministratori$#', ['full_name' => 'Ada Admin', 'email' => 'adm{n}@fuzz.test']],
    ['a', '/impostazioni/password', '#password$#'],
    ['Aquilotto', '/app/profilo', '#^/app/profilo(/password)?$#'],
    ['staff', '/admin/associazioni/nuova', '#nuova$#'],
    ['staff', '/admin/password', '#password$#'],
    ['guest', '/a/fuzz-prova', '#^/a/fuzz-prova$#'],
    ['guest', '/a/fuzz-prova/password-dimenticata', '#dimenticata$#'],
];

$problems = [];
$sent = 0;
foreach ($targets as $t) {
    [$session, $page, $filter] = $t;
    $defaults = $t[3] ?? [];
    [$code, $html] = http($session, 'GET', $page);
    if ($code !== 200) { $problems[] = "PAGINA $page ($session): $code"; continue; }
    $found = array_filter(forms($html), static fn($f) => preg_match($filter, $f['action']));
    if ($found === []) { $problems[] = "NESSUN MODULO $page $filter"; continue; }
    $seen = [];
    foreach ($found as $form) {
        $key = preg_replace('#\d+#', 'N', $form['action']);
        if (isset($seen[$key])) continue; // una sola riga per tipo (es. una sola unità)
        $seen[$key] = true;
        foreach ($form['fields'] as [$name, $type, $value]) {
            if ($name === '_csrf' || $type === 'file') continue;
            foreach ($nasty as $label => $replacement) {
                // le password non le cambiamo davvero: tocchiamo solo i campi della password attuale
                [$c, $body] = http($session, 'POST', $form['action'], encode(payload($form, $name, $replacement, $defaults)));
                $sent++;
                $php = preg_match('/(Fatal error|Warning|Notice|Deprecated|Uncaught|SQLSTATE)/', $body, $m) ? $m[1] : '';
                if ($c >= 500 || $php !== '' || $c === 0) {
                    $problems[] = sprintf('%-4s %-38s %-28s %-10s %s', $c, $form['action'], $name, $label, $php);
                }
                // riprendi la pagina se la sessione è cambiata (es. password cambiata, uscita)
            }
        }
    }
}
// La prova della pagina Moduli può averli spenti: riaccendili, altrimenti la pagina della news non c'è più.
[, $html] = http('a', 'GET', '/configurazione/moduli');
$moduleForm = array_values(array_filter(forms($html), static fn($f) => str_ends_with($f['action'], '/configurazione/moduli')))[0] ?? null;
if ($moduleForm !== null) {
    $body = [];
    foreach (payload($moduleForm) as [$k, $v]) if ($k !== 'modules[]') $body[] = urlencode($k) . '=' . urlencode((string) $v);
    foreach (['card', 'news', 'events'] as $m) $body[] = 'modules%5B%5D=' . $m;
    http('a', 'POST', '/configurazione/moduli', implode('&', $body));
}
// File sbagliati sui caricamenti
$junk = sys_get_temp_dir() . '/fuzz-junk.jpg';
file_put_contents($junk, str_repeat('non sono una immagine ', 50));
foreach ([['a', "/soci/$member", "/soci/$member/foto", 'foto'], ['a', '/configurazione/associazione', '/configurazione/associazione', 'logo'],
          ['a', "/news/$news/modifica", "/news/$news/modifica", 'image'], ['a', '/configurazione/unita', '/configurazione/unita/importa', 'file'],
          ['Aquilotto', '/app/profilo', '/app/profilo/foto', 'foto']] as [$session, $page, $action, $field]) {
    [, $html] = http($session, 'GET', $page);
    $form = array_values(array_filter(forms($html), static fn($f) => $f['action'] === $action))[0] ?? null;
    if ($form === null) { $problems[] = "NESSUN MODULO FILE $action"; continue; }
    $body = [];
    foreach (payload($form) as [$k, $v]) $body[$k] = $v;
    $body[$field] = new CURLFile($junk, 'image/jpeg', 'foto.jpg');
    [$c, $out] = http($session, 'POST', $action, $body, true);
    $sent++;
    if ($c >= 500 || preg_match('/(Fatal error|Warning|Uncaught|SQLSTATE)/', $out)) $problems[] = "$c FILE $action $field";
}
echo "Richieste: $sent\n";
echo $problems === [] ? "Nessun problema\n" : implode("\n", array_unique($problems)) . "\n";
