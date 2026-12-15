<?php

namespace App\Services;

use App\Models\WeldingChecksheet;
use Closure;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class WeldingLetterSequence
{
    public function nextFor(array $data): string
    {
        $letters = $this->letterNumbers(WeldingChecksheet::query()->where($this->criteria($data)));

        return $this->numberToLetter($letters->max() + 1);
    }

    public function nextForCopy(WeldingChecksheet $source, ?array $destination = null): string
    {
        $origin = $this->origin($source);
        $sequenceId = $this->findSequenceId($origin);

        return $this->availableCopyLetter($origin, $sequenceId, $destination);
    }

    /**
     * @param  Closure(array): WeldingChecksheet  $create
     */
    public function createCopy(WeldingChecksheet $source, array $data, Closure $create): WeldingChecksheet
    {
        $origin = $this->origin($source);
        $sequenceId = $this->findSequenceId($origin);
        if ($sequenceId === null) {
            DB::table('welding_letter_sequences')->insertOrIgnore($this->lookupCriteria($origin));
            $sequenceId = $this->findSequenceId($origin);
        }

        if ($sequenceId === null) {
            throw ValidationException::withMessages(['letter_code' => 'The Letter Code sequence could not be saved. Try again.']);
        }

        $data['letter_sequence_id'] = $sequenceId;

        return Cache::lock('welding-letter-sequence:'.$sequenceId, 15)->block(5, function () use ($origin, $sequenceId, $data, $create) {
            $data['letter_code'] = $this->availableCopyLetter($origin, $sequenceId, $data);
            try {
                return $create($data);
            } catch (ValidationException $exception) {
                if (! array_key_exists('duplicate', $exception->errors())) {
                    throw $exception;
                }

                // A different sequence could have claimed this letter for the destination job.
                $data['letter_code'] = $this->availableCopyLetter($origin, $sequenceId, $data);

                return $create($data);
            }
        });
    }

    private function availableCopyLetter(array $origin, ?int $sequenceId, ?array $destination): string
    {
        $members = WeldingChecksheet::query()->where(function (Builder $query) use ($origin, $sequenceId) {
            $query->where(fn (Builder $originals) => $originals->whereNull('letter_sequence_id')->where($origin));

            if ($sequenceId !== null) {
                $query->orWhere('letter_sequence_id', $sequenceId);
            }
        });
        $next = $this->letterNumbers($members)->max() + 1;

        if ($destination !== null) {
            $occupied = $this->letterNumbers(WeldingChecksheet::query()->where($this->criteria($destination)))->flip();
            while ($occupied->has($next)) {
                $next++;
            }
        }

        return $this->numberToLetter($next);
    }

    private function origin(WeldingChecksheet $source): array
    {
        if ($source->letter_sequence_id !== null) {
            $origin = DB::table('welding_letter_sequences')->find($source->letter_sequence_id);

            return $this->criteria((array) $origin);
        }

        return $this->criteria($source->getAttributes());
    }

    private function findSequenceId(array $origin): ?int
    {
        return DB::table('welding_letter_sequences')->where($this->lookupCriteria($origin))->value('id');
    }

    private function lookupCriteria(array $origin): array
    {
        // Use empty strings for optional identifiers so the unique key also covers missing values.
        return array_map(fn ($value) => $value ?? '', $origin);
    }

    private function criteria(array $data): array
    {
        $productionDate = $data['production_date'];

        return [
            'checksheet_type_id' => (int) $data['checksheet_type_id'],
            'item_code' => $this->optionalText($data['item_code'] ?? null),
            'production_date' => $productionDate instanceof DateTimeInterface
                ? $productionDate->format('Y-m-d')
                : date('Y-m-d', strtotime((string) $productionDate)),
            'machine_no' => $this->optionalText($data['machine_no'] ?? null),
            'job_number' => $this->optionalText($data['job_number'] ?? null),
        ];
    }

    private function optionalText(?string $value): ?string
    {
        $value = trim($value ?? '');

        return $value === '' ? null : $value;
    }

    private function letterNumbers(Builder $query): Collection
    {
        return $query->whereNotNull('letter_code')->pluck('letter_code')
            ->map(fn (string $letter) => $this->letterToNumber($letter))
            ->filter(fn (?int $number) => $number !== null);
    }

    private function letterToNumber(string $letter): ?int
    {
        $letter = strtoupper(trim($letter));
        if (! preg_match('/^[A-Z]+$/', $letter)) {
            return null;
        }

        $number = 0;
        foreach (str_split($letter) as $char) {
            $number = ($number * 26) + (ord($char) - ord('A') + 1);
        }

        return $number;
    }

    private function numberToLetter(int $number): string
    {
        $letter = '';
        while ($number > 0) {
            $number--;
            $letter = chr(($number % 26) + ord('A')).$letter;
            $number = intdiv($number, 26);
        }

        return $letter;
    }
}
