<?php
namespace Seo;

/**
 * Single-password login, session cookie and CSRF protection for the web panel.
 *
 * - With SEO_PASSWORD (or SEO_PASSWORD_HASH) set, every page requires login.
 * - Without it, the panel only opens from the same machine (localhost). Anywhere else it
 *   refuses to run, so a forgotten setting can never expose the tool to the internet.
 */
final class Auth
{
    public static function enabled(): bool
    {
        return Config::get('SEO_PASSWORD_HASH') !== '' || Config::get('SEO_PASSWORD') !== '';
    }

    public static function start(): void
    {
        $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
        session_name('seo_session');
        session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'secure' => $https, 'httponly' => true, 'samesite' => 'Lax']);
        session_start();
        $_SESSION['csrf'] ??= bin2hex(random_bytes(16));

        if (isset($_GET['logout'])) {
            session_destroy();
            header('Location: ' . strtok($_SERVER['REQUEST_URI'] ?? '/', '?'));
            exit;
        }
        if (!self::enabled()) {
            if (!in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true)) {
                http_response_code(503);
                self::page('Falta configurar la contraseña', '<p>Por seguridad, este panel no se abre desde internet sin contraseña.</p>'
                    . '<p>Define <code>SEO_PASSWORD</code> como variable de entorno, o copia <code>config.example.php</code> a <code>config.php</code> y rellénala.</p>');
            }
            return;
        }
        if (!empty($_SESSION['auth'])) {
            return;
        }
        $error = '';
        if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['password'])) {
            if (self::verify((string) $_POST['password'])) {
                session_regenerate_id(true);
                $_SESSION['auth'] = true;
                $_SESSION['csrf'] = bin2hex(random_bytes(16));
                header('Location: ' . ($_SERVER['REQUEST_URI'] ?? '/'));
                exit;
            }
            sleep(1); // slows down guessing
            $error = '<p style="color:var(--bad)">Contraseña incorrecta.</p>';
        }
        http_response_code(401);
        self::page('Acceso', $error . '<form method="post"><label>Contraseña</label>'
            . '<input type="password" name="password" autofocus required><p><button class="btn primary">Entrar</button></p></form>');
    }

    private static function verify(string $given): bool
    {
        $hash = Config::get('SEO_PASSWORD_HASH');
        return $hash !== '' ? password_verify($given, $hash) : hash_equals(Config::get('SEO_PASSWORD'), $given);
    }

    /** Rejects POSTs that do not carry this session's token. */
    public static function checkCsrf(): void
    {
        if (!hash_equals($_SESSION['csrf'] ?? '', (string) ($_POST['csrf'] ?? ''))) {
            http_response_code(403);
            exit('La sesión ha caducado. Recarga la página e inténtalo de nuevo.');
        }
    }

    /** Adds the CSRF token to every POST form in the rendered page. */
    public static function injectCsrf(string $html): string
    {
        $field = '<input type="hidden" name="csrf" value="' . htmlspecialchars($_SESSION['csrf'] ?? '', ENT_QUOTES) . '">';
        return preg_replace('/(<form[^>]*method="post"[^>]*>)/i', '$1' . $field, $html);
    }

    private static function page(string $title, string $body): never
    {
        $css = file_get_contents(__DIR__ . '/style.css');
        echo '<!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
            . '<title>' . $title . ' · SEO Analyzer</title><style>' . $css . '</style></head><body><main style="max-width:420px">'
            . '<h1 style="margin-top:48px">SEO<span style="color:var(--accent)">Analyzer</span></h1><div class="card"><h3>' . $title . '</h3>' . $body . '</div></main></body></html>';
        exit;
    }
}
