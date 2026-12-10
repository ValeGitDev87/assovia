<?php
declare(strict_types=1);

namespace Assovia\Core;

/** Sessione dell'utente: avvio sicuro, scadenza per inattività, chiusura. */
final class Session
{
    public static function start(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) return;

        session_name(Config::sessionName());
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'domain' => '',
            'secure' => self::isHttps(),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        ini_set('session.use_strict_mode', '1');
        ini_set('session.gc_maxlifetime', (string) Config::sessionTimeout());
        session_start();
    }

    public static function isHttps(): bool
    {
        return (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off')
            || (int) ($_SERVER['SERVER_PORT'] ?? 0) === 443;
    }

    /** Chiude la sessione se l'utente è rimasto inattivo più del tempo consentito. */
    public static function enforceTimeout(int $timeout): void
    {
        if (empty($_SESSION['user_id'])) return;

        if (time() - (int) ($_SESSION['heartbeat'] ?? 0) > $timeout) {
            self::destroy();
            if (self::wantsJson()) {
                http_response_code(401);
                header('Content-Type: application/json; charset=utf-8');
                header('X-Session-Expired: 1');
                echo json_encode(['error' => true, 'message' => 'Sessione scaduta, effettua di nuovo il login.']);
                exit;
            }
            self::start();
            self::flash('Sessione scaduta, effettua di nuovo il login.', 'error');
            return;
        }
        $_SESSION['heartbeat'] = time();
    }

    public static function destroy(): void
    {
        $_SESSION = [];
        if (session_status() !== PHP_SESSION_ACTIVE) return;

        $params = session_get_cookie_params();
        setcookie(session_name(), '', [
            'expires' => time() - 42000,
            'path' => $params['path'],
            'domain' => $params['domain'],
            'secure' => $params['secure'],
            'httponly' => $params['httponly'],
            'samesite' => $params['samesite'] ?: 'Lax',
        ]);
        session_destroy();
    }

    /** La richiesta arriva da uno script della pagina (si aspetta dati, non una pagina)? */
    public static function wantsJson(): bool
    {
        $accept = strtolower((string) ($_SERVER['HTTP_ACCEPT'] ?? ''));
        return strtolower((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest'
            || str_contains($accept, 'application/json');
    }

    /** Prepara un messaggio da mostrare una sola volta nella pagina successiva. $kind: 'ok' oppure 'error'. */
    public static function flash(string $message, string $kind = 'ok'): void
    {
        $_SESSION['flash'] = ['message' => $message, 'kind' => $kind === 'error' ? 'error' : 'ok'];
    }

    /** Legge e cancella il messaggio preparato con flash(). Restituisce ['message' => ..., 'kind' => ...] o null. */
    public static function takeFlash(): ?array
    {
        $flash = $_SESSION['flash'] ?? null;
        unset($_SESSION['flash']);
        return is_array($flash) && isset($flash['message'], $flash['kind']) ? $flash : null;
    }
}
