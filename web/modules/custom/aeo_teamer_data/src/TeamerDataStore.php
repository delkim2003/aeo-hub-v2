<?php

declare(strict_types=1);

namespace Drupal\aeo_teamer_data;

/**
 * Liest Teamer-Bewerbungen und verwaltet deren Bearbeitungsstatus.
 */
final class TeamerDataStore {

  /**
   * Zeitzone fuer die Geaendert-Zeitstempel.
   */
  private const TIMEZONE = 'Europe/Vienna';

  /**
   * Verzeichnis mit den Datendateien.
   */
  private string $dataDir;

  /**
   * Constructs a TeamerDataStore.
   *
   * @param string|null $dataDir
   *   Optionales Datenverzeichnis (fuer Tests); Default ist das Daten-
   *   verzeichnis der statischen Teamer-Seite im Drupal-Root.
   */
  public function __construct(?string $dataDir = NULL) {
    if ($dataDir === NULL || $dataDir === '') {
      $dataDir = DRUPAL_ROOT . '/teamer-anmeldung/data';
    }
    $this->dataDir = rtrim($dataDir, '/\\');
  }

  /**
   * Gibt das Datenverzeichnis zurueck.
   *
   * @return string
   *   Absoluter Pfad zum Datenverzeichnis.
   */
  public function getDataDir(): string {
    return $this->dataDir;
  }

  /**
   * Gibt den Pfad zur Bewerbungsdatei zurueck.
   *
   * @return string
   *   Pfad zu bewerbungen.jsonl.
   */
  public function getBewerbungenPath(): string {
    return $this->dataDir . '/bewerbungen.jsonl';
  }

  /**
   * Gibt den Pfad zur Statusdatei zurueck.
   *
   * @return string
   *   Pfad zu status.json.
   */
  public function getStatusPath(): string {
    return $this->dataDir . '/status.json';
  }

  /**
   * Gibt alle Eintraege inklusive Status zurueck, neueste zuerst.
   *
   * @return array<int, array{zeit: string, name: string, email: string, status: string, geaendert: string}>
   *   Sortierte Eintraege mit Status 'offen' oder 'abgearbeitet'.
   */
  public function getEntries(): array {
    $rows = $this->readBewerbungen();
    usort($rows, function (array $a, array $b): int {
      return $this->parseTimestamp((string) ($b['zeit'] ?? ''))
        <=> $this->parseTimestamp((string) ($a['zeit'] ?? ''));
    });

    $status = $this->readStatus();
    $entries = [];
    foreach ($rows as $row) {
      $email = trim((string) ($row['email'] ?? ''));
      $info = $status[$this->statusKey($email)] ?? NULL;
      $done = is_array($info) && ($info['status'] ?? '') === 'abgearbeitet';
      $entries[] = [
        'zeit' => (string) ($row['zeit'] ?? ''),
        'name' => (string) ($row['name'] ?? ''),
        'email' => $email,
        'status' => $done ? 'abgearbeitet' : 'offen',
        'geaendert' => $done ? (string) ($info['geaendert'] ?? '') : '',
      ];
    }
    return $entries;
  }

  /**
   * Prueft, ob eine E-Mail in den Bewerbungen vorkommt.
   *
   * @param string $email
   *   Zu pruefende E-Mail-Adresse.
   *
   * @return bool
   *   TRUE, wenn mindestens ein Eintrag die E-Mail enthaelt.
   */
  public function hasEntryEmail(string $email): bool {
    $key = $this->statusKey($email);
    if ($key === '') {
      return FALSE;
    }
    foreach ($this->readBewerbungen() as $row) {
      if ($this->statusKey((string) ($row['email'] ?? '')) === $key) {
        return TRUE;
      }
    }
    return FALSE;
  }

  /**
   * Gibt Zaehler fuer Gesamt, offen und abgearbeitet zurueck.
   *
   * @return array{gesamt: int, offen: int, abgearbeitet: int}
   *   Zaehler ueber alle Eintraege.
   */
  public function getCounts(): array {
    $counts = [
      'gesamt' => 0,
      'offen' => 0,
      'abgearbeitet' => 0,
    ];
    foreach ($this->getEntries() as $entry) {
      $counts['gesamt']++;
      if ($entry['status'] === 'abgearbeitet') {
        $counts['abgearbeitet']++;
      }
      else {
        $counts['offen']++;
      }
    }
    return $counts;
  }

  /**
   * Setzt den Status einer E-Mail und schreibt status.json atomar.
   *
   * @param string $email
   *   E-Mail-Adresse des Eintrags.
   * @param bool $done
   *   TRUE fuer 'abgearbeitet', FALSE fuer 'offen'.
   */
  public function setStatus(string $email, bool $done): void {
    $key = $this->statusKey($email);
    if ($key === '') {
      throw new \InvalidArgumentException('E-Mail-Adresse darf nicht leer sein.');
    }

    $status = $this->readStatus();
    $now = new \DateTimeImmutable('now', new \DateTimeZone(self::TIMEZONE));
    $status[$key] = [
      'status' => $done ? 'abgearbeitet' : 'offen',
      'geaendert' => $now->format(\DateTimeInterface::ATOM),
    ];

    $this->ensureDataDir();
    $json = json_encode(
      $status,
      JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
    );
    if ($json === FALSE) {
      throw new \RuntimeException('Status konnte nicht serialisiert werden.');
    }

    $path = $this->getStatusPath();
    $tmp = $path . '.tmp.' . bin2hex(random_bytes(6));
    if (@file_put_contents($tmp, $json . "\n", LOCK_EX) === FALSE) {
      @unlink($tmp);
      throw new \RuntimeException('Statusdatei konnte nicht geschrieben werden.');
    }
    if (!@rename($tmp, $path)) {
      @unlink($tmp);
      throw new \RuntimeException('Statusdatei konnte nicht ersetzt werden.');
    }
  }

  /**
   * Schaltet den Status einer E-Mail um.
   *
   * @param string $email
   *   E-Mail-Adresse des Eintrags.
   *
   * @return bool
   *   TRUE, wenn der neue Status 'abgearbeitet' ist, sonst FALSE.
   */
  public function toggleStatus(string $email): bool {
    $key = $this->statusKey($email);
    $status = $this->readStatus();
    $current = is_array($status[$key] ?? NULL)
      && ($status[$key]['status'] ?? '') === 'abgearbeitet';
    $new = !$current;
    $this->setStatus($email, $new);
    return $new;
  }

  /**
   * Haengt einen neuen Eintrag an bewerbungen.jsonl an.
   *
   * @param array<string, mixed> $entry
   *   Zu speichernder Eintrag (zeit, name, email).
   *
   * @throws \RuntimeException
   *   Wenn der Eintrag nicht serialisiert oder geschrieben werden kann.
   */
  public function appendEntry(array $entry): void {
    $json = json_encode(
      $entry,
      JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
    );
    if ($json === FALSE) {
      throw new \RuntimeException('Eintrag konnte nicht serialisiert werden.');
    }

    $this->ensureDataDir();
    $written = @file_put_contents(
      $this->getBewerbungenPath(),
      $json . "\n",
      FILE_APPEND | LOCK_EX
    );
    if ($written === FALSE) {
      throw new \RuntimeException('Eintrag konnte nicht geschrieben werden.');
    }
  }

  /**
   * Liest die JSONL-Bewerbungsdatei ein.
   *
   * @return array<int, array<string, mixed>>
   *   Gueltige JSON-Objekte aus der Datei.
   */
  private function readBewerbungen(): array {
    $path = $this->getBewerbungenPath();
    if (!is_file($path) || !is_readable($path)) {
      return [];
    }
    $lines = @file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if ($lines === FALSE) {
      return [];
    }
    $rows = [];
    foreach ($lines as $line) {
      $decoded = json_decode($line, TRUE);
      if (is_array($decoded)) {
        $rows[] = $decoded;
      }
    }
    return $rows;
  }

  /**
   * Liest status.json ein und normalisiert die Schluessel.
   *
   * @return array<string, array{status: string, geaendert: string}>
   *   Statusdaten, Schluessel = kleingeschriebene E-Mail.
   */
  private function readStatus(): array {
    $path = $this->getStatusPath();
    if (!is_file($path) || !is_readable($path)) {
      return [];
    }
    $raw = @file_get_contents($path);
    if ($raw === FALSE || $raw === '') {
      return [];
    }
    $decoded = json_decode($raw, TRUE);
    if (!is_array($decoded)) {
      return [];
    }
    $status = [];
    foreach ($decoded as $email => $info) {
      if (!is_string($email) || !is_array($info)) {
        continue;
      }
      $key = $this->statusKey($email);
      if ($key === '') {
        continue;
      }
      $status[$key] = [
        'status' => (string) ($info['status'] ?? 'offen'),
        'geaendert' => (string) ($info['geaendert'] ?? ''),
      ];
    }
    return $status;
  }

  /**
   * Legt das Datenverzeichnis bei Bedarf an.
   */
  private function ensureDataDir(): void {
    if (!is_dir($this->dataDir) && !@mkdir($this->dataDir, 0775, TRUE)
      && !is_dir($this->dataDir)) {
      throw new \RuntimeException('Datenverzeichnis konnte nicht angelegt werden.');
    }

    $htaccess = $this->dataDir . '/.htaccess';
    if (!is_file($htaccess)) {
      @file_put_contents($htaccess, "Require all denied\n");
    }
  }

  /**
   * Normalisiert eine E-Mail zum Status-Schluessel.
   *
   * @param string $email
   *   E-Mail-Adresse.
   *
   * @return string
   *   Getrimmter, kleingeschriebener Schluessel.
   */
  private function statusKey(string $email): string {
    return strtolower(trim($email));
  }

  /**
   * Wandelt einen ISO-Zeitstempel in einen Unix-Timestamp um.
   *
   * @param string $value
   *   ISO-8601-Zeitstempel.
   *
   * @return int
   *   Unix-Timestamp oder 0 bei ungueltigem Wert.
   */
  private function parseTimestamp(string $value): int {
    $ts = strtotime($value);
    return $ts === FALSE ? 0 : $ts;
  }

}
