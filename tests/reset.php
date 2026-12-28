<?php
// Pulizia dei dati lasciati dalle prove precedenti.
require __DIR__ . '/../src/bootstrap.php';
$pdo = Assovia\Core\Database::pdo();
$repo = new Assovia\Tenant\TenantRepository();
foreach (['alpini-d-italia', 'bersaglieri-test', 'bersaglieri-prova', 'news-prova', 'eventi-prova', 'fuzz-prova', 'soci-prova'] as $slug) {
    $id = $pdo->query("SELECT id FROM tenants WHERE slug = " . $pdo->quote($slug))->fetchColumn();
    if ($id) { $repo->delete((int) $id); echo "eliminata $slug\n"; }
}
$pdo->exec("DELETE t FROM user_tokens t JOIN users u ON u.id = t.user_id WHERE u.email = 'luigi@pizzaioli.test'");
echo "luigi: " . $pdo->exec("DELETE FROM users WHERE email = 'luigi@pizzaioli.test'") . "\n";
