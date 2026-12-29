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
   * Aufbewahrung in Tagen ab dem Status 'abgearbeitet' (Art. 5 Abs. 1 lit. e).
   */
  public const RETENTION_DAYS = 30;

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
   * Der Schluessel 'key' identifiziert einen Eintrag eindeutig ueber einen
   * Hash aus Zeitstempel und E-Mail. Er bleibt auch dann stabil, wenn
   * zwischen dem Laden der Tabelle und dem Klick auf einen Button eine
   * neue Anmeldung eingeht.
   *
   * @return array<int, array{key: string, zeit: string, name: string, email: string, status: string, geaendert: string}>
   *   Sortierte Eintraege mit Status 'offen' oder 'abgearbeitet'. Bei defekter
   *   Statusdatei ist der Status 'unbekannt' (Grund: getStatusError()).
   */
  public function getEntries(): array {
    $rows = $this->readBewerbungen();
    usort($rows, function (array $a, array $b): int {
      return $this->parseTimestamp((string) ($b['zeit'] ?? ''))
        <=> $this->parseTimestamp((string) ($a['zeit'] ?? ''));
    });

    /** @var array<string, int> $emailCounts */
    $emailCounts = [];
    foreach ($rows as $row) {
      $legacy = $this->legacyKey((string) ($row['email'] ?? ''));
      if ($legacy !== '') {
        $emailCounts[$legacy] = ($emailCounts[$legacy] ?? 0) + 1;
      }
    }

    try {
      $status = $this->readStatus();
    }
    catch (\RuntimeException) {
      $status = NULL;
    }
    $entries = [];
    foreach ($rows as $row) {
      $zeit = (string) ($row['zeit'] ?? '');
      $email = trim((string) ($row['email'] ?? ''));
      $info = $status === NULL ? NULL : $this->resolveStatusInfo(
        $status,
        $zeit,
        $email,
        (int) ($emailCounts[$this->legacyKey($email)] ?? 0)
      );
      $done = $info !== NULL && $info['status'] === 'abgearbeitet';
      $entries[] = [
        'key' => $this->entryKey($zeit, $email),
        'zeit' => $zeit,
        'name' => (string) ($row['name'] ?? ''),
        'email' => $email,
        'status' => $status === NULL ? 'unbekannt' : ($done ? 'abgearbeitet' : 'offen'),
        'geaendert' => $done ? $info['geaendert'] : '',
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
    return $this->emailCount($email) > 0;
  }

  /**
   * Prueft, ob ein Eintrag mit dem gegebenen Schluessel existiert.
   *
   * @param string $key
   *   Der eindeutige Eintrag-Schluessel aus getEntries().
   *
   * @return bool
   *   TRUE, wenn ein Eintrag mit diesem Schluessel existiert.
   */
  public function hasEntry(string $key): bool {
    if ($key === '') {
      return FALSE;
    }
    foreach ($this->readBewerbungen() as $row) {
      $zeit = (string) ($row['zeit'] ?? '');
      $email = trim((string) ($row['email'] ?? ''));
      if ($this->entryKey($zeit, $email) === $key) {
        return TRUE;
      }
    }
    return FALSE;
  }

  /**
   * Gibt Zaehler fuer Gesamt, offen und abgearbeitet zurueck.
   *
   * @return array{gesamt: int, offen: int, abgearbeitet: int}
   *   Zaehler ueber alle Eintraege. Eintraege mit unbekanntem Status zaehlen
   *   nur bei 'gesamt'.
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
      elseif ($entry['status'] === 'offen') {
        $counts['offen']++;
      }
    }
    return $counts;
  }

  /**
   * Schaltet den Status eines Eintrags um.
   *
   * Der Eintrag wird ueber den Hash aus Zeitstempel und E-Mail eindeutig
   * identifiziert. Damit wird verhindert, dass ein Toggle-Klick bei einer
   * zwischenzeitlich eingegangenen neuen Anmeldung den falschen Eintrag
   * trifft.
   *
   * @param string $zeit
   *   ISO-Zeitstempel des Eintrags.
   * @param string $email
   *   E-Mail-Adresse des Eintrags.
   *
   * @return bool
   *   TRUE, wenn der neue Status 'abgearbeitet' ist, sonst FALSE.
   *
   * @throws \InvalidArgumentException
   *   Wenn die E-Mail-Adresse leer ist.
   * @throws \RuntimeException
   *   Wenn die Statusdatei beschaedigt oder nicht schreibbar ist.
   */
  public function toggleEntry(string $zeit, string $email): bool {
    $email = trim($email);
    if ($email === '') {
      throw new \InvalidArgumentException('E-Mail-Adresse darf nicht leer sein.');
    }

    $key = $this->entryKey($zeit, $email);
    $lock = $this->acquireStatusLock();
    try {
      $status = $this->readStatus();
      $info = $this->resolveStatusInfo($status, $zeit, $email, $this->emailCount($email));
      $new = !($info !== NULL && $info['status'] === 'abgearbeitet');
      $status[$key] = $this->buildStatusValue($new);
      $this->writeStatus($status);
      return $new;
    }
    finally {
      $this->releaseStatusLock($lock);
    }
  }

  /**
   * Setzt den Status eines Schluessels und schreibt status.json atomar.
   *
   * Bei einer beschaedigten Statusdatei wird nicht ueberschrieben, sondern
   * eine RuntimeException geworfen. Lies- und Schreibvorgaenge sind gegen
   * gleichzeitige Zugriffe ueber eine Datei-Sperre abgesichert.
   *
   * @param string $key
   *   Der Status-Schluessel (Eintrag-Schluessel aus getEntries()).
   * @param bool $done
   *   TRUE fuer 'abgearbeitet', FALSE fuer 'offen'.
   *
   * @throws \InvalidArgumentException
   *   Wenn der Schluessel leer ist.
   * @throws \RuntimeException
   *   Wenn die Statusdatei beschaedigt oder nicht schreibbar ist.
   */
  public function setStatus(string $key, bool $done): void {
    $key = trim($key);
    if ($key === '') {
      throw new \InvalidArgumentException('Status-Schluessel darf nicht leer sein.');
    }

    $lock = $this->acquireStatusLock();
    try {
      $status = $this->readStatus();
      $status[$key] = $this->buildStatusValue($done);
      $this->writeStatus($status);
    }
    finally {
      $this->releaseStatusLock($lock);
    }
  }

  /**
   * Loescht abgearbeitete Anmeldungen nach Ablauf der Aufbewahrungsfrist.
   *
   * Die Frist laeuft ab dem Zeitstempel 'geaendert' des Status
   * 'abgearbeitet'. Offene Anmeldungen bleiben immer erhalten. Fehlt der
   * Zeitstempel, wird er auf jetzt gesetzt, damit die Frist zu laufen beginnt.
   * Entfernt werden die Zeile in bewerbungen.jsonl und die Status-Eintraege.
   *
   * @param \DateTimeImmutable|null $now
   *   Bezugszeitpunkt (fuer Tests); Default ist jetzt.
   *
   * @return int
   *   Anzahl der geloeschten Anmeldungen.
   *
   * @throws \RuntimeException
   *   Wenn eine Datei defekt, nicht lesbar oder nicht schreibbar ist. Bei
   *   defekter Statusdatei wird nichts geloescht.
   */
  public function purgeExpired(?\DateTimeImmutable $now = NULL): int {
    $path = $this->getBewerbungenPath();
    if (!is_file($path)) {
      return 0;
    }
    $now ??= new \DateTimeImmutable('now', new \DateTimeZone(self::TIMEZONE));
    $limit = $now->modify('-' . self::RETENTION_DAYS . ' days')->getTimestamp();

    $lock = $this->acquireStatusLock();
    try {
      $status = $this->readStatus();
      $lines = is_readable($path) ? @file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) : FALSE;
      if ($lines === FALSE) {
        throw new \RuntimeException('Bewerbungsdatei ist nicht lesbar.');
      }

      $keep = [];
      $removed = [];
      $stamped = FALSE;
      foreach ($lines as $line) {
        $row = json_decode($line, TRUE);
        if (!is_array($row)) {
          $keep[] = $line;
          continue;
        }
        $zeit = (string) ($row['zeit'] ?? '');
        $email = trim((string) ($row['email'] ?? ''));
        $info = $this->resolveStatusInfo($status, $zeit, $email, $this->emailCount($email));
        if ($info === NULL || $info['status'] !== 'abgearbeitet') {
          $keep[] = $line;
          continue;
        }
        $done_at = $this->parseTimestamp($info['geaendert']);
        if ($done_at === 0) {
          $status[$this->entryKey($zeit, $email)] = $this->buildStatusValue(TRUE);
          $stamped = TRUE;
          $keep[] = $line;
        }
        elseif ($done_at < $limit) {
          $removed[] = [$this->entryKey($zeit, $email), $this->legacyKey($email)];
        }
        else {
          $keep[] = $line;
        }
      }

      // Zuerst die Personendaten entfernen, dann die Status-Eintraege.
      if ($removed !== []) {
        $this->replaceFile($path, $keep === [] ? '' : implode("\n", $keep) . "\n");
        foreach ($removed as [$key, $legacy]) {
          // Der Legacy-Schluessel enthaelt die E-Mail im Klartext. Er darf auch
          // nicht auf eine zweite Anmeldung derselben Adresse uebergehen.
          unset($status[$key], $status[$legacy]);
        }
      }
      if ($removed !== [] || $stamped) {
        $this->writeStatus($status);
      }
      return count($removed);
    }
    finally {
      $this->releaseStatusLock($lock);
    }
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

    // Gleiche Sperre wie purgeExpired(), sonst ginge eine Anmeldung verloren,
    // die waehrend des Ersetzens der Datei eintrifft.
    $lock = $this->acquireStatusLock();
    try {
      $written = @file_put_contents(
        $this->getBewerbungenPath(),
        $json . "\n",
        FILE_APPEND | LOCK_EX
      );
      if ($written === FALSE) {
        throw new \RuntimeException('Eintrag konnte nicht geschrieben werden.');
      }
    }
    finally {
      $this->releaseStatusLock($lock);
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
   * Liest status.json ein und normalisiert die Werte.
   *
   * Nur eine fehlende Datei (Erstanlage) liefert eine leere Statusmenge. Jeder
   * Defekt wirft, damit der Schreibpfad nie vorhandene Stati ueberschreibt.
   * Zusaetzliche Felder eines Eintrags bleiben erhalten.
   *
   * @return array<string, array{status: string, geaendert: string}>
   *   Statusdaten, Schluessel = Eintrag-Schluessel oder Legacy-E-Mail.
   *
   * @throws \RuntimeException
   *   Wenn die Datei nicht lesbar, leer, kein JSON oder falsch aufgebaut ist.
   */
  private function readStatus(): array {
    $path = $this->getStatusPath();
    // Ein toter Symlink ist keine Erstanlage.
    if (!file_exists($path) && !is_link($path)) {
      return [];
    }
    $raw = is_file($path) && is_readable($path) ? @file_get_contents($path) : FALSE;
    if ($raw === FALSE) {
      throw new \RuntimeException('Statusdatei ist nicht lesbar.');
    }
    if (trim($raw) === '') {
      throw new \RuntimeException('Statusdatei ist leer.');
    }
    $decoded = json_decode($raw, TRUE);
    if (json_last_error() !== JSON_ERROR_NONE) {
      throw new \RuntimeException('Statusdatei ist kein gueltiges JSON.');
    }
    $invalid = 'Statusdatei hat eine ungueltige Struktur.';
    if (!is_array($decoded)) {
      throw new \RuntimeException($invalid);
    }
    $status = [];
    foreach ($decoded as $key => $info) {
      // Listen und numerische Schluessel ergeben hier Integer-Keys.
      $normalized = is_string($key) ? strtolower(trim($key)) : '';
      if ($normalized === '' || isset($status[$normalized]) || !is_array($info)) {
        throw new \RuntimeException($invalid);
      }
      $value = $info['status'] ?? 'offen';
      $changed = $info['geaendert'] ?? '';
      if (!is_string($value) || !is_string($changed)) {
        throw new \RuntimeException($invalid);
      }
      $status[$normalized] = ['status' => $value, 'geaendert' => $changed] + $info;
    }
    return $status;
  }

  /**
   * Prueft die Statusdatei.
   *
   * @return string|null
   *   Beschreibung des Defekts oder NULL, wenn die Datei in Ordnung ist.
   */
  public function getStatusError(): ?string {
    try {
      $this->readStatus();
    }
    catch (\RuntimeException $e) {
      return $e->getMessage();
    }
    return NULL;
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
   * Bildet den eindeutigen Schluessel eines Eintrags.
   *
   * @param string $zeit
   *   ISO-Zeitstempel des Eintrags.
   * @param string $email
   *   E-Mail-Adresse des Eintrags.
   *
   * @return string
   *   SHA-256-Hash aus Zeitstempel und E-Mail.
   */
  private function entryKey(string $zeit, string $email): string {
    return hash('sha256', $zeit . '|' . strtolower(trim($email)));
  }

  /**
   * Normalisiert eine E-Mail zum Legacy-Schluessel.
   *
   * @param string $email
   *   E-Mail-Adresse.
   *
   * @return string
   *   Getrimmter, kleingeschriebener Schluessel.
   */
  private function legacyKey(string $email): string {
    return strtolower(trim($email));
  }

  /**
   * Zaehlt die Eintraege zu einer E-Mail-Adresse.
   *
   * @param string $email
   *   E-Mail-Adresse.
   *
   * @return int
   *   Anzahl der Eintraege mit dieser E-Mail (0 bei leerer Angabe).
   */
  private function emailCount(string $email): int {
    $legacy = $this->legacyKey($email);
    if ($legacy === '') {
      return 0;
    }
    $count = 0;
    foreach ($this->readBewerbungen() as $row) {
      if ($this->legacyKey((string) ($row['email'] ?? '')) === $legacy) {
        $count++;
      }
    }
    return $count;
  }

  /**
   * Loest die Statusinformationen eines Eintrags auf.
   *
   * Zuerst wird der Eintrag-Schluessel abgefragt. Nur wenn die E-Mail
   * genau einmal vorkommt, wird zusaetzlich der Legacy-Schluessel (E-Mail)
   * beruecksichtigt. So kann eine zweite Anmeldung derselben E-Mail nicht
   * faelschlich den Status der ersten uebernehmen.
   *
   * @param array<string, array{status: string, geaendert: string}> $status
   *   Geladene Statusdaten.
   * @param string $zeit
   *   ISO-Zeitstempel des Eintrags.
   * @param string $email
   *   E-Mail-Adresse des Eintrags.
   * @param int $emailCount
   *   Anzahl der Eintraege mit dieser E-Mail.
   *
   * @return array{status: string, geaendert: string}|null
   *   Statusdaten oder NULL, wenn kein Status hinterlegt ist.
   */
  private function resolveStatusInfo(array $status, string $zeit, string $email, int $emailCount): ?array {
    $key = $this->entryKey($zeit, $email);
    $info = $status[$key] ?? NULL;
    if (!is_array($info) && $emailCount === 1) {
      $legacy = $this->legacyKey($email);
      if ($legacy !== '') {
        $info = $status[$legacy] ?? NULL;
      }
    }
    return is_array($info) ? $info : NULL;
  }

  /**
   * Erzeugt einen aktuellen Statuswert mit Wiener Zeitstempel.
   *
   * @param bool $done
   *   TRUE fuer 'abgearbeitet', FALSE fuer 'offen'.
   *
   * @return array{status: string, geaendert: string}
   *   Der neue Statuswert.
   */
  private function buildStatusValue(bool $done): array {
    $now = new \DateTimeImmutable('now', new \DateTimeZone(self::TIMEZONE));
    return [
      'status' => $done ? 'abgearbeitet' : 'offen',
      'geaendert' => $now->format(\DateTimeInterface::ATOM),
    ];
  }

  /**
   * Schreibt status.json atomar.
   *
   * @param array<string, array{status: string, geaendert: string}> $status
   *   Die zu schreibenden Statusdaten.
   *
   * @throws \RuntimeException
   *   Wenn die Datei nicht serialisiert oder ersetzt werden kann.
   */
  private function writeStatus(array $status): void {
    $json = json_encode(
      $status,
      JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
    );
    if ($json === FALSE) {
      throw new \RuntimeException('Status konnte nicht serialisiert werden.');
    }

    $this->replaceFile($this->getStatusPath(), $json . "\n");
  }

  /**
   * Ersetzt den Inhalt einer Datei atomar.
   *
   * @param string $path
   *   Zieldatei.
   * @param string $content
   *   Neuer Inhalt.
   *
   * @throws \RuntimeException
   *   Wenn die Datei nicht geschrieben oder ersetzt werden kann.
   */
  private function replaceFile(string $path, string $content): void {
    $tmp = $path . '.tmp.' . bin2hex(random_bytes(6));
    if (@file_put_contents($tmp, $content, LOCK_EX) === FALSE) {
      @unlink($tmp);
      throw new \RuntimeException(basename($path) . ' konnte nicht geschrieben werden.');
    }
    if (!@rename($tmp, $path)) {
      @unlink($tmp);
      throw new \RuntimeException(basename($path) . ' konnte nicht ersetzt werden.');
    }
  }

  /**
   * Erwirbt eine exklusive Sperre fuer Lese- und Schreibvorgaenge.
   *
   * @return resource
   *   Das geoeffnete Lock-Datei-Handle.
   *
   * @throws \RuntimeException
   *   Wenn die Sperre nicht geoeffnet oder erworben werden kann.
   */
  private function acquireStatusLock() {
    $this->ensureDataDir();
    $lock = @fopen($this->getStatusPath() . '.lock', 'c');
    if ($lock === FALSE) {
      throw new \RuntimeException('Status-Sperre konnte nicht geoeffnet werden.');
    }
    if (!@flock($lock, LOCK_EX)) {
      fclose($lock);
      throw new \RuntimeException('Status-Sperre konnte nicht erworben werden.');
    }
    return $lock;
  }

  /**
   * Gibt eine zuvor erworbene Status-Sperre frei.
   *
   * @param resource $lock
   *   Das Lock-Datei-Handle aus acquireStatusLock().
   */
  private function releaseStatusLock($lock): void {
    @flock($lock, LOCK_UN);
    fclose($lock);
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
