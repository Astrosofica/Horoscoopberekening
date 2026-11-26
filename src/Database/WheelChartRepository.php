<?php

namespace Astro\Database;

use PDO;
use PDOException;
use RuntimeException;

/**
 * Bewaart de tekengegevens van één kaart onder een token.
 *
 * De token staat in de beeld-URL (wheel.php?c=...), zodat het beeld altijd
 * bij de kaart hoort die op de pagina staat. Dezelfde kaart geeft hetzelfde
 * chart_hash en dus hetzelfde token; tab-reloads maken geen nieuwe rijen.
 */
class WheelChartRepository
{
    public const TTL_DAYS = 7;

    private const TOKEN_PATTERN = '/^[a-f0-9]{32}$/';

    private PDO $db;

    public function __construct(?PDO $db = null)
    {
        $this->db = $db ?? Connection::getInstance();
    }

    /**
     * @return array{token: string, created_at: string}
     */
    public function store(array $payload): array
    {
        $json = $this->encode($payload);
        $hash = hash('sha256', $json);

        $this->cleanup();

        $existing = $this->findByHash($hash);
        if ($existing !== null) {
            return $existing;
        }

        // Twee pogingen: bij een race op chart_hash hergebruiken we de winnaar.
        for ($attempt = 0; $attempt < 2; $attempt++) {
            $token = bin2hex(random_bytes(16));

            try {
                $stmt = $this->db->prepare(
                    'INSERT INTO wheel_charts (token, chart_hash, payload, created_at)
                     VALUES (?, ?, ?, NOW())'
                );
                $stmt->execute([$token, $hash, $json]);

                $stored = $this->findByToken($token);
                return $stored !== null
                    ? ['token' => $stored['token'], 'created_at' => $stored['created_at']]
                    : ['token' => $token, 'created_at' => date('Y-m-d H:i:s')];
            } catch (PDOException $e) {
                if ($e->getCode() !== '23000') {
                    throw $e;
                }

                $existing = $this->findByHash($hash);
                if ($existing !== null) {
                    return $existing;
                }

                // Een verlopen rij met dezelfde hash blokkeert de unieke sleutel.
                $delete = $this->db->prepare('DELETE FROM wheel_charts WHERE chart_hash = ?');
                $delete->execute([$hash]);
            }
        }

        throw new RuntimeException('Kon het wielrecord niet opslaan.');
    }

    /**
     * @return array{token: string, chart_hash: string, payload: array, created_at: string}|null
     */
    public function findByToken(string $token): ?array
    {
        if (!preg_match(self::TOKEN_PATTERN, $token)) {
            return null;
        }

        $stmt = $this->db->prepare(
            'SELECT token, chart_hash, payload, created_at
             FROM wheel_charts
             WHERE token = ? AND created_at >= ?'
        );
        $stmt->execute([$token, $this->cutoff()]);
        $row = $stmt->fetch();

        if (!$row) {
            return null;
        }

        $payload = json_decode($row['payload'], true);
        if (!is_array($payload)) {
            return null;
        }

        return [
            'token' => $row['token'],
            'chart_hash' => $row['chart_hash'],
            'payload' => $payload,
            'created_at' => $row['created_at'],
        ];
    }

    /**
     * @return array{token: string, created_at: string}|null
     */
    private function findByHash(string $hash): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT token, created_at
             FROM wheel_charts
             WHERE chart_hash = ? AND created_at >= ?'
        );
        $stmt->execute([$hash, $this->cutoff()]);
        $row = $stmt->fetch();

        return $row ? ['token' => $row['token'], 'created_at' => $row['created_at']] : null;
    }

    public function cleanup(int $days = self::TTL_DAYS): int
    {
        $days = max(1, $days);
        $cutoff = (new \DateTimeImmutable('-' . $days . ' days'))->format('Y-m-d H:i:s');

        $stmt = $this->db->prepare('DELETE FROM wheel_charts WHERE created_at < ?');
        $stmt->execute([$cutoff]);

        return $stmt->rowCount();
    }

    private function cutoff(): string
    {
        return (new \DateTimeImmutable('-' . self::TTL_DAYS . ' days'))->format('Y-m-d H:i:s');
    }

    private function encode(array $payload): string
    {
        $json = json_encode(
            $payload,
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION
        );

        if ($json === false) {
            throw new RuntimeException('Wielgegevens konden niet als JSON worden opgeslagen: ' . json_last_error_msg());
        }

        return $json;
    }
}
