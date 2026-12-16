<?php
declare(strict_types=1);

namespace Assovia\Members;

use Assovia\Geo\GeoRepository;
use Assovia\Structure\Scope;
use Assovia\Structure\UnitRepository;

/**
 * Scheda del socio inviata dal modulo: pulizia e controlli (doc 03 §1).
 * Obbligatori cognome, nome, email (R47: serve per mandare il link dell'app), categoria e consenso privacy (D27),
 * più i campi aggiuntivi segnati obbligatori.
 */
final class MemberForm
{
    /** @var array<string,mixed> dati per members */
    public array $data = [];
    /** @var array<int,string> campo aggiuntivo => valore */
    public array $values = [];
    /** @var list<string> */
    public array $errors = [];
    /** Valori come scritti, per ripresentare il modulo dopo un errore */
    public array $input = [];

    public static function fromPost(array $post, int $tenantId, Scope $scope, array $categories, array $fields, int $memberId = 0): self
    {
        $form = new self();
        $form->input = $post;
        $text = static fn(string $key, int $max) => mb_substr(trim((string) preg_replace('/\s+/u', ' ', (string) ($post[$key] ?? ''))), 0, $max);
        $geo = new GeoRepository();

        $d = [];
        $d['last_name'] = self::capitalize($text('last_name', 80));
        $d['first_name'] = self::capitalize($text('first_name', 80));
        if ($d['last_name'] === '' || $d['first_name'] === '') $form->errors[] = 'Scrivi cognome e nome.';

        $d['gender'] = in_array($post['gender'] ?? '', ['M', 'F'], true) ? $post['gender'] : null;

        $birth = trim((string) ($post['birth_date'] ?? ''));
        $d['birth_date'] = null;
        if ($birth !== '') {
            $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $birth);
            if ($date === false || $date->format('Y-m-d') !== $birth || (int) $date->format('Y') < 1900 || $date > new \DateTimeImmutable('today')) {
                $form->errors[] = 'La data di nascita non è valida.';
            } else {
                $d['birth_date'] = $birth;
            }
        }
        $d['birth_municipality_id'] = $form->municipality($post, 'birth_municipality', $geo, 'Scegli il comune di nascita dall\'elenco, oppure lascialo vuoto.');
        $d['birth_abroad'] = $text('birth_abroad', 80) ?: null;

        $members = new MemberRepository();
        $tax = TaxCode::normalize((string) ($post['tax_code'] ?? ''));
        $d['tax_code'] = null;
        if ($tax !== '') {
            $problem = TaxCode::problem($tax);
            if ($problem !== '') {
                $form->errors[] = $problem;
            } elseif ($members->taxCodeTaken($tenantId, $tax, $memberId)) {
                $form->errors[] = 'Questo codice fiscale è già di un altro socio dell\'associazione.';
            } else {
                $d['tax_code'] = $tax;
            }
        }

        $email = self::email((string) ($post['email'] ?? ''));
        $d['email'] = $email !== '' ? $email : null;
        if ($email === '') {
            $form->errors[] = 'Scrivi l\'email del socio: è lì che riceve il link per entrare nell\'app e scegliere la password.';
        } elseif (!self::validEmail($email)) {
            $form->errors[] = 'L\'email "' . mb_substr($email, 0, 60) . '" non è scritta bene: controlla che ci siano la @ e il punto (es. mario.rossi@gmail.com).';
        } elseif ($members->emailTaken($tenantId, $email, $memberId)) {
            $form->errors[] = 'Questa email è già di un altro socio dell\'associazione.';
        }

        $mobile = $text('mobile', 40);
        $d['mobile'] = $mobile !== '' ? $mobile : null;
        if ($mobile !== '' && !self::validPhone($mobile)) $form->errors[] = 'Il cellulare può contenere solo numeri, spazi e il + iniziale (es. +39 333 1234567).';

        $d['address'] = $text('address', 190) ?: null;
        if (mb_strlen(trim((string) preg_replace('/\s+/u', ' ', (string) ($post['address'] ?? '')))) > 190) $form->errors[] = 'L\'indirizzo è troppo lungo: al massimo 190 caratteri.';
        $d['municipality_id'] = $form->municipality($post, 'municipality', $geo, 'Scegli il comune di residenza dall\'elenco, oppure lascialo vuoto.');
        $postal = str_replace(' ', '', $text('postal_code', 10));
        $d['postal_code'] = $postal !== '' ? $postal : null;
        if ($postal !== '' && !preg_match('/^[0-9]{5}$/', $postal)) $form->errors[] = 'Il CAP deve avere 5 cifre.';

        // Dove è iscritto: un'unità dell'ambito di chi inserisce, oppure direttamente l'associazione.
        $unitId = (int) ($post['unit_id'] ?? 0);
        $unit = $unitId > 0 ? (new UnitRepository())->find($tenantId, $unitId) : null;
        if ($unitId > 0 && ($unit === null || !$scope->allowsUnit($unit))) {
            $form->errors[] = 'Scegli dove è iscritto tra quelli dell\'elenco.';
        } elseif ($unitId === 0 && !$scope->isAll()) {
            $form->errors[] = 'Scegli dove è iscritto.';
        }
        $d['unit_id'] = $unit !== null ? (int) $unit['id'] : null;

        $categoryId = (int) ($post['category_id'] ?? 0);
        $d['category_id'] = array_key_exists($categoryId, $categories) ? $categoryId : null;
        if ($d['category_id'] === null) $form->errors[] = 'Scegli la categoria del socio.';

        $joined = trim($text('joined_year', 10));
        $d['joined_year'] = $joined === '' ? null : (int) $joined;
        if ($joined !== '' && (!ctype_digit($joined) || (int) $joined < 1900 || (int) $joined > MemberRepository::currentYear() + 1)) {
            $form->errors[] = 'L\'anno di iscrizione non è valido.';
        }

        $d['privacy_consent'] = !empty($post['privacy_consent']) ? 1 : 0;
        if ($d['privacy_consent'] === 0) $form->errors[] = 'Serve il consenso al trattamento dei dati.';
        $d['notes'] = mb_substr(trim((string) ($post['notes'] ?? '')), 0, 2000) ?: null;

        // Campi aggiuntivi dell'associazione.
        $posted = (array) ($post['field'] ?? []);
        foreach ($fields as $field) {
            $id = (int) $field['id'];
            $value = mb_substr(trim((string) ($posted[$id] ?? '')), 0, 500);
            $label = $field['label'];
            if ($value === '') {
                if ((int) $field['is_required'] === 1) $form->errors[] = "Compila \"$label\".";
            } elseif ($field['field_type'] === 'number' && !is_numeric(str_replace(',', '.', $value))) {
                $form->errors[] = "\"$label\" deve essere un numero.";
            } elseif ($field['field_type'] === 'date' && \DateTimeImmutable::createFromFormat('!Y-m-d', $value) === false) {
                $form->errors[] = "\"$label\" deve essere una data.";
            } elseif ($field['field_type'] === 'choice' && !in_array($value, explode("\n", (string) $field['options']), true)) {
                $form->errors[] = "Scegli \"$label\" dall'elenco.";
            }
            $form->values[$id] = $value;
        }

        $form->data = $d;
        return $form;
    }

    /** Email come si salva: senza spazi, minuscola. */
    public static function email(string $value): string
    {
        return strtolower((string) preg_replace('/\s+/u', '', $value));
    }

    /** Email accettata: forma valida, lunghezza della colonna, un punto nel dominio (mario@gmail non basta). */
    public static function validEmail(string $email): bool
    {
        return strlen($email) <= 190 && filter_var($email, FILTER_VALIDATE_EMAIL) !== false && str_contains(substr($email, strrpos($email, '@') + 1), '.');
    }

    /** Telefono: cifre con spazi, punti, trattini, barre, parentesi e un + iniziale; almeno 6 cifre. */
    public static function validPhone(string $phone): bool
    {
        return (bool) preg_match('/^\+?[0-9 ().\/-]{6,40}$/', $phone) && preg_match_all('/[0-9]/', $phone) >= 6;
    }

    public function ok(): bool
    {
        return $this->errors === [];
    }

    /** Valori per riempire il modulo partendo da una scheda salvata. */
    public static function inputFromMember(array $member, array $values, GeoRepository $geo): array
    {
        $input = $member;
        $input['birth_municipality_label'] = $geo->label($member['birth_municipality_id'] !== null ? (int) $member['birth_municipality_id'] : null);
        $input['municipality_label'] = $geo->label($member['municipality_id'] !== null ? (int) $member['municipality_id'] : null);
        $input['field'] = $values;
        return $input;
    }

    /** Comune scelto dall'elenco (campo nascosto con l'id + testo scritto). */
    private function municipality(array $post, string $name, GeoRepository $geo, string $message): ?int
    {
        $id = (int) ($post[$name . '_id'] ?? 0);
        $label = trim((string) ($post[$name . '_label'] ?? ''));
        if ($id > 0 && $geo->municipality($id) !== null) return $id;
        if ($id > 0 || $label !== '') $this->errors[] = $message;
        return null;
    }

    /** "ROSSI" o "rossi" diventa "Rossi"; "de luca" diventa "De Luca". */
    private static function capitalize(string $value): string
    {
        if ($value === '') return '';
        if ($value !== mb_strtoupper($value) && $value !== mb_strtolower($value)) return $value;
        return mb_convert_case(mb_strtolower($value), MB_CASE_TITLE);
    }
}
