<?php
declare(strict_types=1);

// Crea un'associazione con il suo titolare (chi sottoscrive l'abbonamento).
// Uso:  php bin/create-tenant.php --name="Associazione Bersaglieri" --email=titolare@esempio.it
// Facoltativi:  --full-name="Mario Rossi"  --password=...  --demo
// Senza --password ne viene generata una e mostrata una sola volta.

use Assovia\Auth\UserRepository;
use Assovia\Core\Config;
use Assovia\Core\Database;
use Assovia\Tenant\TenantRepository;

if (PHP_SAPI !== 'cli') exit(1);
require dirname(__DIR__) . '/src/bootstrap.php';

$options = getopt('', ['name:', 'email:', 'full-name:', 'password:', 'demo']);
$name = trim((string) ($options['name'] ?? ''));
$email = strtolower(trim((string) ($options['email'] ?? '')));
$fullName = trim((string) ($options['full-name'] ?? '')) ?: 'Titolare';
$password = (string) ($options['password'] ?? '');
$isDemo = isset($options['demo']);

$fail = static function (string $message): never {
    fwrite(STDERR, $message . PHP_EOL);
    exit(1);
};

if ($name === '' || $email === '') {
    $fail('Uso: php bin/create-tenant.php --name="Associazione" --email=titolare@esempio.it [--full-name=...] [--password=...] [--demo]');
}
if (mb_strlen($name) > 150) $fail('Il nome è troppo lungo (massimo 150 caratteri).');
if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190) $fail('Indirizzo email non valido.');

$generated = $password === '';
if ($generated) $password = rtrim(strtr(base64_encode(random_bytes(12)), '+/', '-_'), '=');
if (strlen($password) < 10) $fail('La password deve avere almeno 10 caratteri.');

try {
    $pdo = Database::pdo();
    $tenants = new TenantRepository($pdo);
    $pdo->beginTransaction();
    $slug = $tenants->uniqueSlug($name);
    $tenantId = $tenants->create($name, $slug, $isDemo);
    (new UserRepository($pdo))->create($tenantId, $email, password_hash($password, PASSWORD_DEFAULT), $fullName, UserRepository::ROLE_ADMIN, true);
    $pdo->commit();
} catch (PDOException $error) {
    if (isset($pdo) && $pdo->inTransaction()) $pdo->rollBack();
    $fail('Operazione non riuscita: ' . $error->getMessage());
}

echo "Associazione creata: $name" . ($isDemo ? ' (demo)' : '') . PHP_EOL;
echo 'Accesso: ' . Config::absoluteUrl('/a/' . $slug) . PHP_EOL;
echo "Titolare: $email" . PHP_EOL;
if ($generated) echo "Password generata (annotala ora, non verrà più mostrata): $password" . PHP_EOL;
