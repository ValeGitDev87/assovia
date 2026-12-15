<?php
declare(strict_types=1);

namespace Assovia\Tenant;

use Assovia\Core\Database;
use PDO;

/** Impostazioni di un'associazione scelte nella procedura guidata: marchio, approvazione, matricola, moduli. */
final class SettingsRepository
{
    public const TEMPLATES = [
        'classic' => ['label' => 'Classica', 'hint' => 'Fascia in alto col colore, logo a sinistra, foto a destra.'],
        'modern' => ['label' => 'Moderna', 'hint' => 'Sfondo pieno col colore, logo grande in filigrana, dati in bianco.'],
        'essential' => ['label' => 'Essenziale', 'hint' => 'Fondo chiaro, logo piccolo, una linea col colore. Molto leggibile.'],
    ];

    /** Chi approva i nuovi soci (doc 02 §4 passo 5). */
    public const APPROVAL_MODES = [
        'none' => ['label' => 'Nessuna approvazione', 'hint' => 'Il socio inserito è subito attivo.'],
        'admins' => ['label' => 'Approva l\'amministratore', 'hint' => 'Ogni nuovo socio resta in attesa finché un amministratore non lo approva.'],
        'managers' => ['label' => 'Approvano i responsabili', 'hint' => 'Ogni responsabile approva i soci del suo ambito. L\'amministratore può sempre approvare.'],
    ];

    /** Moduli che l'associazione può accendere o spegnere. */
    public const MODULES = [
        'card' => ['label' => 'Tessera digitale', 'hint' => 'Il socio mostra la tessera dal telefono, la scarica o la stampa.'],
        'news' => ['label' => 'News', 'hint' => 'Notizie per tutta l\'associazione, per una regione o per un\'unità.'],
        'events' => ['label' => 'Eventi', 'hint' => 'Eventi con iscrizione online, posti e scadenza.'],
    ];

    private PDO $db;

    public function __construct(?PDO $db = null)
    {
        $this->db = $db ?? Database::pdo();
    }

    public function find(int $tenantId): ?array
    {
        $statement = $this->db->prepare(
            'SELECT id, name, slug, brand_color, logo_path, card_template, is_demo, setup_step, setup_completed_at,
                    structure_unlocked, approval_mode, member_number_prefix, member_number_next
               FROM tenants WHERE id = ? AND is_platform = 0'
        );
        $statement->execute([$tenantId]);
        return $statement->fetch() ?: null;
    }

    /** R38: finita la configurazione la struttura (i livelli) non si cambia, salvo che lo staff l'abbia riaperta. */
    public static function structureLocked(array $settings): bool
    {
        return !empty($settings['setup_completed_at']) && (int) ($settings['structure_unlocked'] ?? 0) === 0;
    }

    /** Lo staff riapre la modifica (true); si richiude da sola al salvataggio successivo (false). */
    public function setStructureUnlocked(int $tenantId, bool $unlocked): void
    {
        $this->db->prepare('UPDATE tenants SET structure_unlocked = ?, updated_at = ? WHERE id = ?')
            ->execute([$unlocked ? 1 : 0, Database::now(), $tenantId]);
    }

    public function updateBrand(int $tenantId, string $name, string $color, string $template): void
    {
        $this->db->prepare('UPDATE tenants SET name = ?, brand_color = ?, card_template = ?, updated_at = ? WHERE id = ?')
            ->execute([$name, $color, $template, Database::now(), $tenantId]);
    }

    public function setLogo(int $tenantId, ?string $path): void
    {
        $this->db->prepare('UPDATE tenants SET logo_path = ?, updated_at = ? WHERE id = ?')
            ->execute([$path, Database::now(), $tenantId]);
    }

    public function setApproval(int $tenantId, string $mode): void
    {
        $this->db->prepare('UPDATE tenants SET approval_mode = ?, updated_at = ? WHERE id = ?')
            ->execute([$mode, Database::now(), $tenantId]);
    }

    public function setNumbering(int $tenantId, ?string $prefix, int $next): void
    {
        $this->db->prepare('UPDATE tenants SET member_number_prefix = ?, member_number_next = ?, updated_at = ? WHERE id = ?')
            ->execute([$prefix, $next, Database::now(), $tenantId]);
    }

    /** Segna il passo raggiunto nella procedura guidata (non si torna mai indietro). */
    public function reachStep(int $tenantId, int $step): void
    {
        $this->db->prepare('UPDATE tenants SET setup_step = GREATEST(setup_step, ?), updated_at = ? WHERE id = ?')
            ->execute([$step, Database::now(), $tenantId]);
    }

    public function completeSetup(int $tenantId): void
    {
        $now = Database::now();
        $this->db->prepare('UPDATE tenants SET setup_completed_at = COALESCE(setup_completed_at, ?), updated_at = ? WHERE id = ?')
            ->execute([$now, $now, $tenantId]);
    }

    /** @return array<string,bool> modulo => acceso. Senza righe salvate sono tutti accesi. */
    public function modules(int $tenantId): array
    {
        $statement = $this->db->prepare('SELECT module, enabled FROM tenant_modules WHERE tenant_id = ?');
        $statement->execute([$tenantId]);
        $saved = $statement->fetchAll(PDO::FETCH_KEY_PAIR);
        $modules = [];
        foreach (array_keys(self::MODULES) as $module) {
            $modules[$module] = !array_key_exists($module, $saved) || (int) $saved[$module] === 1;
        }
        return $modules;
    }

    /** @param list<string> $enabled */
    public function setModules(int $tenantId, array $enabled): void
    {
        $statement = $this->db->prepare(
            'INSERT INTO tenant_modules (tenant_id, module, enabled, updated_at) VALUES (?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE enabled = VALUES(enabled), updated_at = VALUES(updated_at)'
        );
        $now = Database::now();
        foreach (array_keys(self::MODULES) as $module) {
            $statement->execute([$tenantId, $module, in_array($module, $enabled, true) ? 1 : 0, $now]);
        }
    }
}
