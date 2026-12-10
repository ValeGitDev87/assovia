<?php
declare(strict_types=1);

// Crea un super admin (staff della piattaforma): vede le associazioni e i loro amministratori, mai i soci.
// Uso:  php bin/create-admin.php --email=tu@assovia.it
// Facoltativi:  --full-name="Mario Rossi"  --password=...
// Senza --password ne viene generata una e mostrata una sola volta.
// Al primo utilizzo crea anche l'associazione interna "ASSOVIA" a cui appartiene lo staff.

use Assovia\Auth\UserRepository;
use Assovia\Core\Database;
use Assovia\Tenant\TenantRepository;

if (PHP_SAPI !== 'cli') exit(1);
require dirname(__DIR__) . '/src/bootstrap.php';

$options = getopt('', ['email:', 'full-name:', 'password:']);
$email = strtolower(trim((string) ($options['email'] ?? '')));
$fullName = trim((string) ($options['full-name'] ?? '')) ?: 'Staff ASSOVIA';
$password = (string) ($options['password'] ?? '');

$fail = static function (string $message): never {
    fwrite(STDERR, $message . PHP_EOL);
    exit(1);
};

if ($email === '') $fail('Uso: php bin/create-admin.php --email=tu@assovia.it [--full-name=...] [--password=...]');
if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190) $fail('Indirizzo email non valido.');

$generated = $password === '';
if ($generated) $password = rtrim(strtr(base64_encode(random_bytes(12)), '+/', '-_'), '=');
if (strlen($password) < 10) $fail('La password deve avere almeno 10 caratteri.');

try {
    $pdo = Database::pdo();
    $tenants = new TenantRepository($pdo);
    $users = new UserRepository($pdo);

    $pdo->beginTransaction();
    $platform = $tenants->findPlatform();
    $tenantId = $platform !== null
        ? (int) $platform['id']
        : $tenants->create('ASSOVIA', $tenants->uniqueSlug('assovia-piattaforma'), false, true);
    if ($users->emailExists($tenantId, $email)) {
        $pdo->rollBack();
        $fail('Esiste già un membro dello staff con questa email.');
    }
    $users->create($tenantId, $email, password_hash($password, PASSWORD_DEFAULT), $fullName, UserRepository::ROLE_ADMIN, false, true);
    $pdo->commit();
} catch (PDOException $error) {
    if (isset($pdo) && $pdo->inTransaction()) $pdo->rollBack();
    $fail('Operazione non riuscita: ' . $error->getMessage());
}

echo "Super admin creato: $email (accesso da /accesso-staff)" . PHP_EOL;
if ($generated) echo "Password generata (annotala ora, non verrà più mostrata): $password" . PHP_EOL;
