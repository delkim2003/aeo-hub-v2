<?php

declare(strict_types=1);

namespace Drupal\aeo_challenges;

/**
 * Reads video duration from MP4/MOV files via mvhd-box parsing.
 *
 * Pure PHP — no ffmpeg, getID3, or other dependencies.
 * PHP 8 compatible, no arrow functions (consistent with project style).
 */
final class VideoDuration {

  /**
   * Returns the duration in seconds, or NULL if not parseable.
   *
   * @param string $filepath
   *   Absolute path to the video file.
   *
   * @return float|null
   *   Duration in seconds, or NULL if the file is not parseable.
   */
  public static function getDuration(string $filepath): ?float {
    if (!is_file($filepath) || !is_readable($filepath)) {
      return NULL;
    }

    $fh = fopen($filepath, 'rb');
    if (!$fh) {
      return NULL;
    }

    try {
      $result = self::findMoovAndParse($fh);
    }
    finally {
      fclose($fh);
    }

    if ($result === NULL || $result['timescale'] <= 0) {
      return NULL;
    }

    return (float) $result['duration'] / (float) $result['timescale'];
  }

  /**
   * Seeks through top-level boxes to find 'moov', then parses 'mvhd' inside it.
   *
   * Handles mdat-before-moov by skipping over boxes.
   *
   * @param resource $fh
   *   Open file handle positioned at byte 0.
   *
   * @return array{timescale: int, duration: int}|null
   *   The timescale and duration, or NULL if not found.
   */
  private static function findMoovAndParse($fh): ?array {
    $file_size = fstat($fh)['size'] ?? 0;
    $pos = 0;

    while ($pos < $file_size - 8) {
      fseek($fh, $pos);
      $header = fread($fh, 8);
      if ($header === FALSE || strlen($header) < 8) {
        break;
      }

      $box_size = unpack('Nsize', substr($header, 0, 4))['size'];
      $box_type = substr($header, 4, 4);

      // Extended size (size == 1): next 8 bytes are the real 64-bit size.
      if ($box_size === 1) {
        $ext = fread($fh, 8);
        if ($ext === FALSE || strlen($ext) < 8) {
          break;
        }
        $box_size = unpack('Jsize', $ext)['size'];
        $data_offset = $pos + 16;
      }
      else {
        // Size == 0 means box extends to end of file.
        if ($box_size === 0) {
          $box_size = $file_size - $pos;
        }
        $data_offset = $pos + 8;
      }

      if ($box_type === 'moov') {
        return self::parseMvhdInMoov($fh, $data_offset, $box_size - ($data_offset - $pos));
      }

      // Skip to next box.
      $pos += $box_size;
      if ($box_size < 1) {
        break;
      }
    }

    return NULL;
  }

  /**
   * Searches inside the moov box for the mvhd atom and parses it.
   *
   * @param resource $fh
   *   Open file handle positioned at the moov box.
   * @param int $moov_data_start
   *   Byte offset where moov box data begins.
   * @param int $moov_data_len
   *   Length of the moov box data.
   *
   * @return array{timescale: int, duration: int}|null
   *   The timescale and duration, or NULL if not found.
   */
  private static function parseMvhdInMoov($fh, int $moov_data_start, int $moov_data_len): ?array {
    $moov_end = $moov_data_start + $moov_data_len;
    $pos = $moov_data_start;

    while ($pos < $moov_end - 8) {
      fseek($fh, $pos);
      $header = fread($fh, 8);
      if ($header === FALSE || strlen($header) < 8) {
        break;
      }

      $box_size = unpack('Nsize', substr($header, 0, 4))['size'];
      $box_type = substr($header, 4, 4);

      if ($box_size === 1) {
        $ext = fread($fh, 8);
        if ($ext === FALSE || strlen($ext) < 8) {
          break;
        }
        $box_size = unpack('Jsize', $ext)['size'];
        $data_start = $pos + 16;
      }
      else {
        if ($box_size === 0) {
          $box_size = $moov_end - $pos;
        }
        $data_start = $pos + 8;
      }

      if ($box_type === 'mvhd') {
        return self::parseMvhdData($fh, $data_start);
      }

      $pos += $box_size;
      if ($box_size < 1) {
        break;
      }
    }

    return NULL;
  }

  /**
   * Parses the mvhd box data to extract timescale and duration.
   *
   * ISO/IEC 14496-12 (ISO Base Media File Format):
   *   Offset 0: 1 byte version (0 or 1)
   *   Offset 1: 3 bytes flags
   *   Version 0:
   *     Offset  4: creation_time (4 bytes)
   *     Offset  8: modification_time (4 bytes)
   *     Offset 12: timescale (4 bytes)
   *     Offset 16: duration (4 bytes)
   *   Version 1:
   *     Offset  4: creation_time (8 bytes)
   *     Offset 12: modification_time (8 bytes)
   *     Offset 20: timescale (4 bytes)
   *     Offset 24: duration (8 bytes)
   *
   * Offsets above are from the start of mvhd box DATA (after size+type header).
   *
   * @param resource $fh
   *   Open file handle positioned at the mvhd box data start.
   * @param int $data_start
   *   Byte offset where mvhd box data starts (after the 8-byte header).
   *
   * @return array{timescale: int, duration: int}|null
   *   The timescale and duration, or NULL if not parseable.
   */
  private static function parseMvhdData($fh, int $data_start): ?array {
    fseek($fh, $data_start);
    // Read enough bytes for either version (version 1 needs 32 bytes after header).
    $raw = fread($fh, 32);
    if ($raw === FALSE || strlen($raw) < 20) {
      return NULL;
    }

    $version = ord($raw[0]);

    if ($version === 0) {
      // 32-bit values at offsets 4, 8, 12, 16 from mvhd data start.
      // (Length >= 20 already ensured above.)
      $timescale = unpack('N', substr($raw, 12, 4))[1];
      $duration = unpack('N', substr($raw, 16, 4))[1];
    }
    elseif ($version === 1) {
      // 64-bit creation/modification, 32-bit timescale, 64-bit duration.
      if (strlen($raw) < 32) {
        return NULL;
      }
      $timescale = unpack('N', substr($raw, 20, 4))[1];
      // 64-bit duration: high 32 bits at offset 24, low 32 at offset 28.
      $dur_high = unpack('N', substr($raw, 24, 4))[1];
      $dur_low  = unpack('N', substr($raw, 28, 4))[1];
      $duration = ($dur_high * 0x100000000) + $dur_low;
    }
    else {
      return NULL;
    }

    if ($timescale <= 0) {
      return NULL;
    }

    return [
      'timescale' => (int) $timescale,
      'duration' => (int) $duration,
    ];
  }

}
