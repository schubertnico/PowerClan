<?php

declare(strict_types=1);

namespace PowerClan\Tests\Integration;

use PHPUnit\Framework\Attributes\Test;

/**
 * Integration tests for authentication system (session-based, BUG-011 fix)
 */
class AuthenticationTest extends IntegrationTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        require_once __DIR__ . '/../../admin/functions.inc.php';
        // Ensure a session is already active so pc_session_start() becomes a no-op
        // and does not overwrite the $_SESSION values set by the test.
        if (session_status() === PHP_SESSION_NONE) {
            @session_start();
        }
        $_SESSION = [];
        self::$conn->query('DELETE FROM pc_login_attempts');
    }

    protected function tearDown(): void
    {
        $_SESSION = [];
        parent::tearDown();
    }

    // =========================================================================
    // checklogin() – session-based
    // =========================================================================

    #[Test]
    public function checkloginSucceedsWithValidSession(): void
    {
        global $loggedin, $pcadmin;

        $memberId = $this->createMember([
            'nick' => 'TestUser',
            'email' => 'test@example.com',
            'password' => password_hash('TestPassword123', PASSWORD_DEFAULT),
        ]);

        $_SESSION['member_id'] = $memberId;

        checklogin();

        $this->assertSame('YES', $loggedin);
        $this->assertSame('TestUser', $pcadmin['nick']);
    }

    #[Test]
    public function checkloginFailsWithoutSession(): void
    {
        global $loggedin;

        $_SESSION = [];

        checklogin();

        $this->assertSame('NO', $loggedin);
    }

    #[Test]
    public function checkloginFailsWithNonExistentMember(): void
    {
        global $loggedin;

        $_SESSION['member_id'] = 99999;

        checklogin();

        $this->assertSame('NO', $loggedin);
    }

    #[Test]
    public function checkloginFailsWithZeroMemberId(): void
    {
        global $loggedin;

        $_SESSION['member_id'] = 0;

        checklogin();

        $this->assertSame('NO', $loggedin);
    }

    // =========================================================================
    // pc_can() permission helper
    // =========================================================================

    #[Test]
    public function pcCanReturnsTrueForSuperadmin(): void
    {
        global $pcadmin;

        $pcadmin = ['superadmin' => 'YES'];

        $this->assertTrue(pc_can('member_add'));
        $this->assertTrue(pc_can('news_del'));
        $this->assertTrue(pc_can('wars_edit'));
    }

    #[Test]
    public function pcCanReturnsTrueOnlyForGrantedPermissions(): void
    {
        global $pcadmin;

        $pcadmin = [
            'superadmin' => 'NO',
            'news_add' => 'YES',
            'news_edit' => 'NO',
        ];

        $this->assertTrue(pc_can('news_add'));
        $this->assertFalse(pc_can('news_edit'));
        $this->assertFalse(pc_can('wars_del'));
    }

    // =========================================================================
    // Permission stored values
    // =========================================================================

    #[Test]
    public function superadminHasAllPermissions(): void
    {
        $adminId = $this->createAdmin(['superadmin' => 'YES']);
        $admin = $this->getMember($adminId);

        $this->assertSame('YES', $admin['superadmin']);
        $this->assertSame('YES', $admin['member_add']);
        $this->assertSame('YES', $admin['news_add']);
        $this->assertSame('YES', $admin['wars_add']);
    }

    #[Test]
    public function regularMemberHasNoAdminPermissions(): void
    {
        $memberId = $this->createMember();
        $member = $this->getMember($memberId);

        $this->assertSame('NO', $member['superadmin']);
        $this->assertSame('NO', $member['member_add']);
        $this->assertSame('NO', $member['news_add']);
        $this->assertSame('NO', $member['wars_add']);
    }

    #[Test]
    public function memberCanHaveSelectivePermissions(): void
    {
        $memberId = $this->createMember([
            'news_add' => 'YES',
            'news_edit' => 'YES',
            'news_del' => 'NO',
        ]);
        $member = $this->getMember($memberId);

        $this->assertSame('YES', $member['news_add']);
        $this->assertSame('YES', $member['news_edit']);
        $this->assertSame('NO', $member['news_del']);
    }

    // =========================================================================
    // checklogin(): Passwortwechsel (M7), Leerlauf (N14), gelöschtes Konto
    // =========================================================================

    private function setPwChanged(int $memberId, int $time): void
    {
        $stmt = self::$conn->prepare('UPDATE pc_members SET pw_changed = ? WHERE id = ?');
        $stmt->bind_param('ii', $time, $memberId);
        $stmt->execute();
        $stmt->close();
    }

    #[Test]
    public function checkloginRejectsSessionOlderThanPasswordChange(): void
    {
        global $loggedin, $pcadmin;

        $memberId = $this->createMember(['nick' => 'Zweitgeraet']);
        $_SESSION['member_id'] = $memberId;
        $_SESSION['logged_in_at'] = time() - 600;
        $_SESSION['last_activity'] = time() - 60;
        $this->setPwChanged($memberId, time() - 30);

        checklogin();

        $this->assertSame('NO', $loggedin);
        $this->assertSame([], $pcadmin);
        $this->assertArrayNotHasKey('member_id', $_SESSION);
        $this->assertStringContainsString('Passwort wurde geändert', (string) $_SESSION['login_notice']);
        $this->assertSame('warning', $_SESSION['login_notice_type']);
    }

    #[Test]
    public function checkloginAcceptsSessionNewerThanPasswordChange(): void
    {
        global $loggedin;

        $memberId = $this->createMember();
        $this->setPwChanged($memberId, time() - 600);
        $_SESSION['member_id'] = $memberId;
        $_SESSION['logged_in_at'] = time() - 60;

        checklogin();

        $this->assertSame('YES', $loggedin);
    }

    #[Test]
    public function checkloginRejectsLegacySessionAfterPasswordChange(): void
    {
        global $loggedin;

        // Sitzung ohne logged_in_at (aus 2.3) gilt als älter als jeder Passwortwechsel
        $memberId = $this->createMember();
        $this->setPwChanged($memberId, time() - 5);
        $_SESSION['member_id'] = $memberId;

        checklogin();

        $this->assertSame('NO', $loggedin);
    }

    #[Test]
    public function refreshAfterPasswordChangeKeepsOwnSessionValid(): void
    {
        global $loggedin;

        $memberId = $this->createMember();
        $_SESSION['member_id'] = $memberId;
        $_SESSION['logged_in_at'] = time() - 3600;
        $_SESSION['last_activity'] = time() - 10;

        // So macht es profile.php: erst pw_changed setzen, dann die eigene Sitzung erneuern
        $this->setPwChanged($memberId, time());
        pc_session_refresh_after_password_change();

        $this->assertGreaterThanOrEqual(time() - 1, $_SESSION['logged_in_at']);
        checklogin();
        $this->assertSame('YES', $loggedin);

        // Eine zweite, ältere Sitzung desselben Mitglieds wäre ungültig
        $_SESSION['logged_in_at'] = time() - 3600;
        checklogin();
        $this->assertSame('NO', $loggedin);
    }

    #[Test]
    public function checkloginLogsOutAfterIdleTimeout(): void
    {
        global $loggedin;

        $memberId = $this->createMember();
        $_SESSION['member_id'] = $memberId;
        $_SESSION['logged_in_at'] = time() - PC_SESSION_IDLE_TIMEOUT - 600;
        $_SESSION['last_activity'] = time() - PC_SESSION_IDLE_TIMEOUT - 1;

        checklogin();

        $this->assertSame('NO', $loggedin);
        $this->assertArrayNotHasKey('member_id', $_SESSION);
        $this->assertStringContainsString('120 Minuten ohne Aktivität', (string) $_SESSION['login_notice']);
    }

    #[Test]
    public function checkloginRefreshesLastActivity(): void
    {
        global $loggedin;

        $memberId = $this->createMember();
        $_SESSION['member_id'] = $memberId;
        $_SESSION['logged_in_at'] = time() - PC_SESSION_IDLE_TIMEOUT;
        $_SESSION['last_activity'] = time() - PC_SESSION_IDLE_TIMEOUT + 60;

        checklogin();

        $this->assertSame('YES', $loggedin);
        $this->assertGreaterThanOrEqual(time() - 1, $_SESSION['last_activity']);
        $this->assertSame(120, intdiv(PC_SESSION_IDLE_TIMEOUT, 60));
    }

    #[Test]
    public function checkloginForgetsDeletedMember(): void
    {
        global $loggedin;

        $_SESSION['member_id'] = 99999;
        $_SESSION['csrf_token'] = 'alt';

        checklogin();

        $this->assertSame('NO', $loggedin);
        $this->assertArrayNotHasKey('member_id', $_SESSION);
        $this->assertArrayNotHasKey('csrf_token', $_SESSION);
    }

    // =========================================================================
    // Sitzung: Anmelden, Abmelden, Token (M14, N6)
    // =========================================================================

    #[Test]
    public function sessionLoginRenewsCsrfToken(): void
    {
        $_SESSION['csrf_token'] = 'vorher';
        $_SESSION['login_notice'] = 'alt';

        pc_session_login(5);

        $this->assertSame(5, $_SESSION['member_id']);
        $this->assertNotSame('vorher', $_SESSION['csrf_token']);
        $this->assertSame(64, strlen($_SESSION['csrf_token']));
        $this->assertArrayNotHasKey('login_notice', $_SESSION);
        $this->assertSame($_SESSION['logged_in_at'], $_SESSION['last_activity']);
    }

    #[Test]
    public function sessionLogoutLeavesNoticeOnly(): void
    {
        $_SESSION = ['member_id' => 5, 'csrf_token' => 'x', 'logged_in_at' => time()];

        pc_session_logout('Du wurdest abgemeldet.');

        $this->assertSame(['login_notice' => 'Du wurdest abgemeldet.', 'login_notice_type' => 'success'], $_SESSION);
        $this->assertSame(['text' => 'Du wurdest abgemeldet.', 'type' => 'success'], pc_session_take_notice());
        $this->assertSame(['text' => '', 'type' => 'info'], pc_session_take_notice());
    }

    #[Test]
    public function logoutTokenMustMatchSessionToken(): void
    {
        $_SESSION['csrf_token'] = str_repeat('a', 64);

        $this->assertTrue(pc_admin_logout_token_valid(str_repeat('a', 64)));
        $this->assertFalse(pc_admin_logout_token_valid(''));
        $this->assertFalse(pc_admin_logout_token_valid(str_repeat('b', 64)));
        $this->assertSame('index.php?logout=YES&token=' . str_repeat('a', 64), pc_admin_logout_url());

        unset($_SESSION['csrf_token']);
        $this->assertFalse(pc_admin_logout_token_valid(''));
    }

    // =========================================================================
    // Anmeldung mit Drossel (M1)
    // =========================================================================

    private function createLoginMember(string $email, string $password = 'Richtig123'): int
    {
        return $this->createMember([
            'email' => $email,
            'password' => password_hash($password, PASSWORD_DEFAULT),
        ]);
    }

    private function insertAttempt(string $ip, string $email, int $time): void
    {
        $stmt = self::$conn->prepare('INSERT INTO pc_login_attempts (ip, email, time) VALUES (?, ?, ?)');
        $stmt->bind_param('ssi', $ip, $email, $time);
        $stmt->execute();
        $stmt->close();
    }

    private function countAttempts(): int
    {
        $result = self::$conn->query('SELECT COUNT(*) FROM pc_login_attempts');
        $row = $result->fetch_row();

        return (int) $row[0];
    }

    #[Test]
    public function loginSucceedsWithCorrectPassword(): void
    {
        $memberId = $this->createLoginMember('login@example.com');

        $result = pc_admin_attempt_login(self::$conn, ' Login@Example.com ', 'Richtig123', '198.51.100.1');

        $this->assertSame(['status' => 'ok', 'member_id' => $memberId, 'wait' => 0], $result);
    }

    #[Test]
    public function wrongPasswordIsRecorded(): void
    {
        $this->createLoginMember('login@example.com');

        $result = pc_admin_attempt_login(self::$conn, 'login@example.com', 'Falsch', '198.51.100.1');

        $this->assertSame('failed', $result['status']);
        $this->assertSame(1, $this->countAttempts());
        $row = self::$conn->query('SELECT ip, email FROM pc_login_attempts')->fetch_assoc();
        $this->assertSame(['ip' => '198.51.100.1', 'email' => 'login@example.com'], $row);
    }

    #[Test]
    public function tenthFailureLocksEvenTheCorrectPassword(): void
    {
        $this->createLoginMember('opfer@example.com');

        for ($i = 1; $i <= 9; $i++) {
            $this->assertSame('failed', pc_admin_attempt_login(self::$conn, 'opfer@example.com', 'Falsch' . $i, '198.51.100.2')['status'], (string) $i);
        }
        $tenth = pc_admin_attempt_login(self::$conn, 'opfer@example.com', 'Falsch10', '198.51.100.2');
        $this->assertSame('throttled', $tenth['status']);
        $this->assertGreaterThan(PC_LOGIN_WINDOW - 5, $tenth['wait']);
        $this->assertLessThanOrEqual(PC_LOGIN_WINDOW, $tenth['wait']);

        $correct = pc_admin_attempt_login(self::$conn, 'opfer@example.com', 'Richtig123', '198.51.100.2');
        $this->assertSame('throttled', $correct['status']);
        $this->assertSame(0, $correct['member_id']);
        // Gesperrte Versuche zählen nicht weiter
        $this->assertSame(10, $this->countAttempts());
    }

    #[Test]
    public function emailIsLockedAcrossChangingIps(): void
    {
        $this->createLoginMember('opfer@example.com');
        $now = time();
        for ($i = 0; $i < 10; $i++) {
            $this->insertAttempt('203.0.113.' . $i, 'opfer@example.com', $now - 60);
        }

        $result = pc_admin_attempt_login(self::$conn, 'Opfer@example.com', 'Richtig123', '192.0.2.99');

        $this->assertSame('throttled', $result['status']);
        $this->assertGreaterThan(0, $result['wait']);
    }

    #[Test]
    public function ipIsLockedAcrossChangingEmails(): void
    {
        $this->createLoginMember('anderer@example.com');
        $now = time();
        for ($i = 0; $i < 10; $i++) {
            $this->insertAttempt('192.0.2.50', 'raten' . $i . '@example.com', $now - 30);
        }

        $this->assertSame('throttled', pc_admin_attempt_login(self::$conn, 'anderer@example.com', 'Richtig123', '192.0.2.50')['status']);
        $this->assertSame('ok', pc_admin_attempt_login(self::$conn, 'anderer@example.com', 'Richtig123', '192.0.2.51')['status']);
    }

    #[Test]
    public function oldFailuresDoNotCountAndAreCleanedUp(): void
    {
        $this->createLoginMember('login@example.com');
        $now = time();
        for ($i = 0; $i < 10; $i++) {
            $this->insertAttempt('192.0.2.7', 'login@example.com', $now - PC_LOGIN_WINDOW - 10);
        }
        $this->insertAttempt('192.0.2.8', 'uralt@example.com', $now - PC_LOGIN_RETENTION - 10);

        $this->assertSame(0, pc_login_throttle_wait(self::$conn, '192.0.2.7', 'login@example.com'));
        $result = pc_admin_attempt_login(self::$conn, 'login@example.com', 'Richtig123', '192.0.2.7');

        $this->assertSame('ok', $result['status']);
        // Erfolg löscht die Einträge der E-Mail, Aufräumen den Eintrag älter als einen Tag
        $this->assertSame(0, $this->countAttempts());
    }

    #[Test]
    public function successDeletesOnlyEntriesOfThatEmail(): void
    {
        $this->createLoginMember('login@example.com');
        $now = time();
        $this->insertAttempt('192.0.2.9', 'login@example.com', $now - 10);
        $this->insertAttempt('192.0.2.9', 'jemand@example.com', $now - 10);

        pc_admin_attempt_login(self::$conn, 'login@example.com', 'Richtig123', '192.0.2.9');

        $this->assertSame(1, $this->countAttempts());
    }

    #[Test]
    public function waitTimeEndsWhenTenthNewestFailureExpires(): void
    {
        $now = time();
        // 12 Fehlversuche: der zehntneueste ist 300 s alt → noch 600 s warten
        for ($i = 0; $i < 12; $i++) {
            $this->insertAttempt('192.0.2.10', 'x@example.com', $now - 30 * $i - 30);
        }

        $wait = pc_login_throttle_wait(self::$conn, '192.0.2.10', 'y@example.com');

        $this->assertGreaterThanOrEqual(PC_LOGIN_WINDOW - 300 - 2, $wait);
        $this->assertLessThanOrEqual(PC_LOGIN_WINDOW - 300, $wait);
    }

    #[Test]
    public function unknownEmailFailsLikeWrongPassword(): void
    {
        $result = pc_admin_attempt_login(self::$conn, 'niemand@example.com', 'egal12345', '192.0.2.11');

        $this->assertSame('failed', $result['status']);
        $this->assertSame(1, $this->countAttempts());
    }

    #[Test]
    public function legacyBase64PasswordIsUpgraded(): void
    {
        $memberId = $this->createMember([
            'email' => 'alt@example.com',
            'password' => base64_encode('AltesPasswort'),
        ]);

        $this->assertSame($memberId, pc_admin_verify_credentials(self::$conn, 'alt@example.com', 'AltesPasswort'));
        $member = $this->getMember($memberId);
        $this->assertStringStartsWith('$2y$', $member['password']);
        $this->assertTrue(password_verify('AltesPasswort', $member['password']));
    }

    #[Test]
    public function passwordIsNotTrimmedOnLogin(): void
    {
        $memberId = $this->createLoginMember('leer@example.com', ' mit Leerzeichen ');

        $this->assertSame($memberId, pc_admin_verify_credentials(self::$conn, 'leer@example.com', ' mit Leerzeichen '));
        $this->assertSame(0, pc_admin_verify_credentials(self::$conn, 'leer@example.com', 'mit Leerzeichen'));
    }

    #[Test]
    public function throttleFallsBackToSessionWithoutTable(): void
    {
        // Ohne Tabelle (update.php fehlt) bremst die Drossel wenigstens je Sitzung
        $log = (string) tempnam(sys_get_temp_dir(), 'pclog');
        $previousLog = ini_set('error_log', $log);
        self::$conn->query('RENAME TABLE pc_login_attempts TO pc_login_attempts_weg');
        try {
            for ($i = 0; $i < 10; $i++) {
                pc_login_record_failure(self::$conn, '192.0.2.12', 'x@example.com');
            }
            $this->assertCount(10, $_SESSION['login_failures']);
            $this->assertGreaterThan(0, pc_login_throttle_wait(self::$conn, '192.0.2.12', 'x@example.com'));
            $this->assertStringContainsString('pc_login_attempts', (string) file_get_contents($log));
        } finally {
            self::$conn->query('RENAME TABLE pc_login_attempts_weg TO pc_login_attempts');
            ini_set('error_log', $previousLog === false ? '' : $previousLog);
            @unlink($log);
        }
    }
}
