<?php

declare(strict_types=1);

/**
 * PowerClan - Admin Session Helper
 *
 * Serverseitige PHP-Session statt Passwort-Hash im Cookie.
 *
 * In der Sitzung stehen:
 * - member_id      angemeldetes Mitglied
 * - logged_in_at   Zeitpunkt der Anmeldung (bzw. des eigenen Passwortwechsels);
 *                  ist pc_members.pw_changed jünger, ist die Sitzung ungültig
 * - last_activity  letzter Seitenaufruf, für die Leerlauf-Abmeldung
 * - csrf_token     ein Token je Sitzung, wird beim Anmelden erneuert
 * - login_notice   einmalige Meldung für das Anmeldeformular
 *
 * @copyright 2001-2026 PowerScripts
 * @license   MIT License
 */

/** Leerlauf-Abmeldung nach 120 Minuten ohne Seitenaufruf. */
const PC_SESSION_IDLE_TIMEOUT = 7200;

/**
 * Startet die Admin-Sitzung (Cookie nur für HTTP, SameSite=Lax).
 */
function pc_session_start(): void
{
    if (session_status() !== PHP_SESSION_NONE) {
        return;
    }
    session_name('pc_session');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => !empty($_SERVER['HTTPS']),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    ini_set('session.use_strict_mode', '1');
    session_start();
}

/**
 * Erneuert die Sitzungs-ID, sofern das gefahrlos möglich ist
 * (aktive Sitzung, noch keine Ausgabe).
 */
function pc_session_regenerate(): void
{
    if (session_status() === PHP_SESSION_ACTIVE && !headers_sent()) {
        session_regenerate_id(true);
    }
}

/**
 * Meldet ein Mitglied an: neue Sitzungs-ID, neues CSRF-Token,
 * Anmelde- und Aktivitätszeitpunkt.
 */
function pc_session_login(int $memberId): void
{
    pc_session_start();
    pc_session_regenerate();
    $now = time();
    $_SESSION['member_id'] = $memberId;
    $_SESSION['logged_in_at'] = $now;
    $_SESSION['last_activity'] = $now;
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    unset($_SESSION['login_notice'], $_SESSION['login_notice_type'], $_SESSION['login_error'], $_SESSION['login_email']);
}

/**
 * Meldet ab: Sitzungsdaten löschen und eine neue, leere Sitzung beginnen.
 * Optional bleibt eine Meldung für das Anmeldeformular stehen
 * (etwa „Du wurdest abgemeldet.“).
 *
 * @param string $notice Meldung für das Anmeldeformular (leer = keine)
 * @param string $type   Bootstrap-Farbe der Meldung: success, warning oder info
 */
function pc_session_logout(string $notice = '', string $type = 'success'): void
{
    pc_session_start();
    $_SESSION = [];
    pc_session_regenerate();
    if ($notice !== '') {
        $_SESSION['login_notice'] = $notice;
        $_SESSION['login_notice_type'] = $type;
    }
}

/**
 * ID des angemeldeten Mitglieds oder 0.
 */
function pc_session_current_member_id(): int
{
    pc_session_start();
    return (int) ($_SESSION['member_id'] ?? 0);
}

/**
 * Nach dem eigenen Passwortwechsel aufrufen (nachdem pc_members.pw_changed
 * auf time() gesetzt wurde): Die eigene Sitzung bleibt gültig, bekommt eine
 * neue ID und gilt als ab jetzt angemeldet. Alle anderen Sitzungen dieses
 * Mitglieds sind älter als pw_changed und werden von checklogin() verworfen.
 */
function pc_session_refresh_after_password_change(): void
{
    pc_session_start();
    pc_session_regenerate();
    $now = time();
    $_SESSION['logged_in_at'] = $now;
    $_SESSION['last_activity'] = $now;
}

/**
 * @deprecated seit 2.4, stattdessen pc_session_refresh_after_password_change()
 */
function pc_session_rotate_after_password_change(): void
{
    pc_session_refresh_after_password_change();
}

/**
 * Holt die einmalige Meldung für das Anmeldeformular ab und löscht sie.
 *
 * @return array{text: string, type: string}
 */
function pc_session_take_notice(): array
{
    pc_session_start();
    $notice = [
        'text' => (string) ($_SESSION['login_notice'] ?? ''),
        'type' => (string) ($_SESSION['login_notice_type'] ?? 'info'),
    ];
    unset($_SESSION['login_notice'], $_SESSION['login_notice_type']);

    return $notice;
}
