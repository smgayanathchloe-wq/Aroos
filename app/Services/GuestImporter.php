<?php

namespace App\Services;

use App\Models\Wedding;
use App\Outreach\Phone;
use Illuminate\Support\Str;

/**
 * Guest list import from .xlsx / .csv: preview (validate, find duplicates)
 * first, then create only the rows marked "new". Existing guests are never
 * changed, so re-importing the same file is harmless.
 */
class GuestImporter
{
    public const MAX_ROWS = 3000;

    private const HEADERS = [
        'name' => ['guest name', 'name', 'full name', 'guest', 'jina', 'mgeni'],
        'first_name' => ['first name', 'firstname', 'first', 'given name'],
        'last_name' => ['last name', 'lastname', 'surname', 'family name'],
        'phone' => ['phone', 'phone number', 'mobile', 'mobile number', 'simu', 'namba', 'whatsapp', 'tel'],
        'email' => ['email', 'e-mail', 'email address', 'barua pepe'],
        'party_count' => ['party', 'party count', 'party size', 'pax', 'people', 'guests', 'number of guests', 'idadi', 'seats'],
        'group_label' => ['invitation type', 'type', 'group', 'category', 'relationship', 'relation', 'kundi', 'aina'],
        'side' => ['side', 'upande'],
        'notes' => ['notes', 'note', 'comment', 'comments', 'maelezo'],
    ];

    public function __construct(private Wedding $wedding) {}

    /** @return array{rows: array<int, array<string, mixed>>, errors: array<int, string>, counts: array<string, int>} */
    public function preview(string $path): array
    {
        try {
            $raw = SpreadsheetRows::read($path);
        } catch (\Throwable $e) {
            return ['rows' => [], 'errors' => ['Could not read the file: '.$e->getMessage()], 'counts' => []];
        }
        if (count($raw) < 2) {
            return ['rows' => [], 'errors' => ['The file has no rows under the header.'], 'counts' => []];
        }

        $map = $this->mapHeaders(array_shift($raw));
        if (! isset($map['name']) && ! isset($map['first_name'])) {
            return ['rows' => [], 'errors' => ['No name column found. Name a column "Guest Name" (or "First name" / "Last name").'], 'counts' => []];
        }

        $existing = [];
        foreach ($this->wedding->guests()->get(['first_name', 'last_name', 'phone']) as $g) {
            $existing[$this->nameKey($g->fullName())] = true;
            if ($p = Phone::normalize($g->phone)) {
                $existing['p:'.$p] = true;
            }
        }

        $rows = [];
        $errors = [];
        $seen = [];
        foreach ($raw as $i => $line) {
            $line = array_map('trim', $line);
            if (implode('', $line) === '') {
                continue;
            }
            if (count($rows) >= self::MAX_ROWS) {
                $errors[] = 'Stopped at '.self::MAX_ROWS.' rows. Split the file and import the rest separately.';
                break;
            }
            $row = $this->normalize($line, $map, $i + 2);
            $keys = array_filter([$this->nameKey(trim($row['first_name'].' '.$row['last_name'])), $row['phone_key'] ? 'p:'.$row['phone_key'] : null]);

            if ($row['first_name'] === '') {
                $row['status'] = 'invalid';
                $row['issues'][] = 'No name';
            } elseif (array_intersect_key($existing, array_flip($keys))) {
                $row['status'] = 'exists';
                $row['issues'][] = 'Already on the guest list';
            } elseif (array_intersect_key($seen, array_flip($keys))) {
                $row['status'] = 'duplicate';
                $row['issues'][] = 'Duplicate of row '.$seen[array_values(array_intersect($keys, array_keys($seen)))[0]];
            } else {
                $row['status'] = 'new';
                foreach ($keys as $k) {
                    $seen[$k] = $row['line'];
                }
            }
            $rows[] = $row;
        }

        return ['rows' => $rows, 'errors' => $errors, 'counts' => array_count_values(array_column($rows, 'status')) + ['new' => 0]];
    }

    /** @return int guests created */
    public function import(array $rows): int
    {
        $created = 0;
        foreach ($rows as $row) {
            if (($row['status'] ?? null) !== 'new') {
                continue;
            }
            $this->wedding->guests()->create([
                'first_name' => Str::limit($row['first_name'], 100, ''),
                'last_name' => $row['last_name'] !== '' ? Str::limit($row['last_name'], 100, '') : null,
                'phone' => $row['phone'] ?: null,
                'email' => $row['email'] ?: null,
                'party_count' => $row['party_count'],
                'group_label' => $row['group_label'] ?: null,
                'side' => $row['side'],
                'notes' => $row['notes'] ?: null,
            ]);
            $created++;
        }

        return $created;
    }

    private function normalize(array $line, array $map, int $lineNo): array
    {
        $get = fn (string $f) => isset($map[$f]) ? (string) ($line[$map[$f]] ?? '') : '';
        $issues = [];

        $first = $get('first_name');
        $last = $get('last_name');
        if ($first === '' && ($full = preg_replace('/\s+/', ' ', $get('name'))) !== '') {
            [$first, $last] = array_pad(explode(' ', $full, 2), 2, '');
        }

        $phone = mb_substr($get('phone'), 0, 30);
        $phoneKey = Phone::normalize($phone);
        if ($phone !== '' && ! $phoneKey) {
            $issues[] = 'Phone looks wrong';
        }

        $email = $get('email');
        if ($email !== '' && ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $issues[] = 'Email ignored (invalid)';
            $email = '';
        }

        $partyRaw = $get('party_count');
        $party = (int) preg_replace('/\D/', '', $partyRaw) ?: 1;
        if ($party > 20) {
            $issues[] = 'Party size capped at 20';
            $party = 20;
        }

        $sideRaw = Str::lower($get('side'));
        $side = match (true) {
            $sideRaw === 'a' || Str::contains($sideRaw, ['bride', 'bibi', 'partner a']) => 'partner_a',
            $sideRaw === 'b' || Str::contains($sideRaw, ['groom', 'bwana', 'partner b']) => 'partner_b',
            default => 'both',
        };

        return [
            'line' => $lineNo, 'first_name' => $first, 'last_name' => $last, 'phone' => $phone, 'phone_key' => $phoneKey,
            'email' => $email, 'party_count' => $party, 'group_label' => mb_substr($get('group_label'), 0, 100),
            'side' => $side, 'notes' => mb_substr($get('notes'), 0, 1000), 'issues' => $issues,
        ];
    }

    private function mapHeaders(array $header): array
    {
        $map = [];
        foreach ($header as $i => $h) {
            $h = Str::of($h)->lower()->replace(['_', '-', '.'], ' ')->squish()->value();
            foreach (self::HEADERS as $field => $aliases) {
                if (! isset($map[$field]) && in_array($h, $aliases, true)) {
                    $map[$field] = $i;
                }
            }
        }

        return $map;
    }

    private function nameKey(string $name): string
    {
        return 'n:'.Str::lower(preg_replace('/\s+/', ' ', trim($name)));
    }
}
