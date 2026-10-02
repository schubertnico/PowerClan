<?php

declare(strict_types=1);

namespace PowerClan\Tests\Security;

use PHPUnit\Framework\TestCase;

/**
 * Tests to verify SQL injection protection
 *
 * These tests verify that the codebase uses prepared statements
 * and doesn't have SQL injection vulnerabilities.
 *
 * Bis 2.3 lief die Suche ins Leere: Der Pfad __DIR__ . '/../../..' zeigte auf den
 * Ordner ÜBER dem Projekt und enthielt in jedem Treffer „tests“, sodass alle
 * Dateien übersprungen wurden. Jetzt wird genau der PowerClan-Ordner durchsucht
 * und filesFound() stellt sicher, dass das so bleibt.
 */
class SQLInjectionTest extends TestCase
{
    /**
     * @var array<string, string> Projektdateien (relativer Pfad => Inhalt)
     */
    private array $phpFiles = [];

    protected function setUp(): void
    {
        parent::setUp();

        $root = (string) realpath(__DIR__ . '/../..');
        // Verzeichnisse ohne Projektcode gar nicht erst betreten
        $iterator = new \RecursiveIteratorIterator(new \RecursiveCallbackFilterIterator(
            new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS),
            static fn (\SplFileInfo $current): bool => !$current->isDir()
                || preg_match('~^(vendor|tests|coverage|coverage-report|logs|node_modules|\..+)$~', $current->getFilename()) !== 1
        ));

        foreach ($iterator as $file) {
            if (!$file instanceof \SplFileInfo || !$file->isFile() || $file->getExtension() !== 'php') {
                continue;
            }
            $relative = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));
            // Skip vendor, tests, tool caches and tool configs
            if (preg_match('~^(vendor|tests|coverage|coverage-report|logs|\.[^/]+)/~', $relative) === 1
                || in_array($relative, ['phpstan-bootstrap.php', 'rector.php'], true)
            ) {
                continue;
            }
            $content = file_get_contents($file->getPathname());
            if ($content !== false) {
                $this->phpFiles[$relative] = $content;
            }
        }
    }

    public function testFilesFound(): void
    {
        $this->assertArrayHasKey('functions.inc.php', $this->phpFiles);
        $this->assertArrayHasKey('admin/header.inc.php', $this->phpFiles);
        $this->assertArrayHasKey('admin/functions.inc.php', $this->phpFiles);
        $this->assertGreaterThan(20, count($this->phpFiles));
    }

    public function testNoDirectVariableInSqlQueries(): void
    {
        // Variable direkt in einem SQL-String (auch mit prepare() wäre das eine Lücke)
        $dangerousPatterns = [
            '/["\'][^"\']*\bWHERE\s+\w+\s*=\s*[\'"]?\$\w+/i',
            '/["\'][^"\']*\bVALUES\s*\([^)"\']*\$\w+/i',
            '/["\'][^"\']*\bSET\s+\w+\s*=\s*[\'"]?\$\w+/i',
        ];

        $violations = [];
        foreach ($this->phpFiles as $file => $content) {
            foreach ($dangerousPatterns as $pattern) {
                if (preg_match($pattern, $content, $matches) === 1) {
                    $violations[] = ['file' => $file, 'pattern' => $matches[0]];
                }
            }
        }

        $this->assertEmpty(
            $violations,
            'Found potential SQL injection vulnerabilities: ' . print_r($violations, true)
        );
    }

    public function testAllSqlQueriesUsePreparedStatements(): void
    {
        $queryPattern = '/\$\w+->query\s*\(\s*["\'][^"\']*\$/i';
        $violations = [];

        foreach ($this->phpFiles as $file => $content) {
            // Look for query() with variable interpolation
            if (preg_match($queryPattern, $content, $matches) === 1) {
                $violations[] = ['file' => $file, 'match' => $matches[0]];
            }
        }

        $this->assertEmpty(
            $violations,
            'Found query() calls with variable interpolation (use prepare() instead): ' . print_r($violations, true)
        );
    }

    public function testPreparedStatementsUseBindParam(): void
    {
        $prepareWithoutBind = [];

        foreach ($this->phpFiles as $file => $content) {
            // Statements mit Platzhalter (->prepare('…?…') oder db_prepare($conn, '…?…'))
            preg_match_all(
                '/(?:->prepare|(?<!function )\bdb_prepare)\s*\((?:\s*\$\w+\s*,)?\s*([\'"])((?:(?!\1).)*)\1/s',
                $content,
                $prepareMatches
            );
            $withPlaceholder = count(array_filter($prepareMatches[2], static fn (string $sql): bool => str_contains($sql, '?')));
            if ($withPlaceholder === 0) {
                continue;
            }

            $bindCount = preg_match_all('/->bind_param\s*\(/i', $content)
                + preg_match_all('/->execute\s*\(\s*\[/i', $content);

            if ($withPlaceholder > $bindCount) {
                $prepareWithoutBind[] = ['file' => $file, 'prepares' => $withPlaceholder, 'binds' => $bindCount];
            }
        }

        $this->assertEmpty(
            $prepareWithoutBind,
            'Some files have more prepared statements with placeholders than bind_param() calls: ' .
            print_r($prepareWithoutBind, true)
        );
    }

    public function testNoStringConcatenationInSql(): void
    {
        // Pattern for SQL with string concatenation
        $dangerousPatterns = [
            '/["\']SELECT[^"\']*["\']\s*\.\s*\$/i',
            '/["\']INSERT[^"\']*["\']\s*\.\s*\$/i',
            '/["\']UPDATE[^"\']*["\']\s*\.\s*\$/i',
            '/["\']DELETE[^"\']*["\']\s*\.\s*\$/i',
        ];

        $violations = [];
        foreach ($this->phpFiles as $file => $content) {
            foreach ($dangerousPatterns as $pattern) {
                if (preg_match($pattern, $content, $matches) === 1) {
                    $violations[] = ['file' => $file, 'match' => substr($matches[0], 0, 50) . '...'];
                }
            }
        }

        $this->assertEmpty(
            $violations,
            'Found SQL queries with string concatenation: ' . print_r($violations, true)
        );
    }

    /**
     * Test that common SQL injection payloads would be escaped
     */
    public function testSqlInjectionPayloadsAreNeutralized(): void
    {
        $payloads = [
            "'; DROP TABLE users; --",
            "1' OR '1'='1",
            "1; DELETE FROM members WHERE '1'='1",
            "admin'--",
            "' UNION SELECT * FROM pc_members --",
            "1' AND (SELECT COUNT(*) FROM pc_members) > 0 --",
        ];

        foreach ($payloads as $payload) {
            // When properly escaped, these should be safe strings
            $escaped = e($payload);

            // The escaped version should not contain unescaped quotes
            $this->assertStringNotContainsString("'", $escaped, "Payload not properly escaped: $payload");
        }
    }
}
