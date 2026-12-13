<?php

namespace App\Import;

/**
 * What an import did, or would do when it was only a simulation (ATB-5.10): how many records of
 * each kind were created or were already there, and every problem found with the sheet and the
 * row it is in. Any problem means nothing is saved.
 */
final class ImportReport
{
    /** @var array<string, array{created: int, existing: int}> */
    private array $counts = [];

    /** @var list<array{sheet: string, row: int|null, message: string}> */
    private array $problems = [];

    public function __construct(public readonly bool $simulated) {}

    public function created(string $kind): void
    {
        $this->counts[$kind]['created'] = ($this->counts[$kind]['created'] ?? 0) + 1;
        $this->counts[$kind]['existing'] ??= 0;
    }

    public function existing(string $kind): void
    {
        $this->counts[$kind]['existing'] = ($this->counts[$kind]['existing'] ?? 0) + 1;
        $this->counts[$kind]['created'] ??= 0;
    }

    public function problem(string $sheet, ?int $row, string $message): void
    {
        $this->problems[] = ['sheet' => $sheet, 'row' => $row, 'message' => $message];
    }

    public function failed(): bool
    {
        return $this->problems !== [];
    }

    /** @return array{simulated: bool, saved: bool, counts: array<string, array{created: int, existing: int}>, problems: list<array{sheet: string, row: int|null, message: string}>} */
    public function toArray(): array
    {
        return [
            'simulated' => $this->simulated,
            // Saved only when it was for real and nothing was wrong.
            'saved' => ! $this->simulated && ! $this->failed(),
            'counts' => $this->counts,
            'problems' => $this->problems,
        ];
    }
}
