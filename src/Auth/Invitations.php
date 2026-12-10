<?php
declare(strict_types=1);

namespace Assovia\Auth;

use Assovia\Core\Config;
use Assovia\Mail\Mailer;

/**
 * Email con il link per scegliere la password: invito al primo accesso e password dimenticata.
 * Le password non si mandano mai per email (difetto del sistema di riferimento da non ripetere).
 */
final class Invitations
{
    /** Crea l'invito e manda l'email. Restituisce il link, da mostrare anche a schermo. */
    public static function invite(int $tenantId, int $userId, string $email, string $fullName, string $tenantName): string
    {
        $link = Config::absoluteUrl('/password/' . (new TokenRepository())->issue($tenantId, $userId, TokenRepository::INVITE));
        Mailer::send(
            $email,
            $fullName,
            'Il tuo accesso a ' . $tenantName,
            "Ciao $fullName,\n\n"
            . "sei stato aggiunto alla piattaforma di $tenantName.\n"
            . "Per entrare la prima volta scegli la tua password da questo link (valido " . TokenRepository::INVITE_HOURS . " ore):\n\n"
            . "$link\n\n"
            . "Se non ti aspettavi questa email, ignorala.\n",
            $tenantName,
        );
        return $link;
    }

    public static function reset(int $tenantId, int $userId, string $email, string $fullName, string $tenantName): void
    {
        $link = Config::absoluteUrl('/password/' . (new TokenRepository())->issue($tenantId, $userId, TokenRepository::RESET));
        Mailer::send(
            $email,
            $fullName,
            'Nuova password per ' . $tenantName,
            "Ciao $fullName,\n\n"
            . "abbiamo ricevuto una richiesta per cambiare la tua password.\n"
            . "Scegli la nuova password da questo link (valido " . TokenRepository::RESET_HOURS . " ora):\n\n"
            . "$link\n\n"
            . "Se non sei stato tu, ignora questa email: la password attuale resta valida.\n",
            $tenantName,
        );
    }
}
