<?php

declare(strict_types=1);

namespace Drupal\business_ledger\Service;

/**
 * Tally of what an import did (or would do, in dry-run mode).
 */
final class SyncResult {

  public int $clientsCreated = 0;
  public int $clientsUpdated = 0;
  public int $invoicesCreated = 0;
  public int $invoicesUpdated = 0;

  /**
   * Records that were intentionally not imported.
   *
   * @var array<int, array{type: string, identifier: string, reason: string}>
   */
  public array $skipped = [];

  /**
   * Records that failed with an exception.
   *
   * @var array<int, array{type: string, identifier: string, reason: string}>
   */
  public array $errors = [];

  public function skip(string $type, string $identifier, string $reason): void {
    $this->skipped[] = [
      'type' => $type,
      'identifier' => $identifier,
      'reason' => $reason,
    ];
  }

  public function error(string $type, string $identifier, string $reason): void {
    $this->errors[] = [
      'type' => $type,
      'identifier' => $identifier,
      'reason' => $reason,
    ];
  }

}
