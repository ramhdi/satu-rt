<?php

namespace App\Support;

/**
 * A problem worth showing that does not block saving (spec §6.5: real documents are
 * inconsistent). `code` is stable for clients; `message` is Bahasa Indonesia.
 */
final readonly class Warning
{
    /** @param array<string, mixed> $context e.g. the ids of possible duplicates */
    public function __construct(public string $code, public string $message, public array $context = []) {}

    /** @return array{code: string, message: string, context: array<string, mixed>} */
    public function toArray(): array
    {
        return ['code' => $this->code, 'message' => $this->message, 'context' => $this->context];
    }

    /** Warning for a code returned by App\Support\Nik::warnings(). */
    public static function fromNik(string $code): self
    {
        return new self($code, match ($code) {
            Nik::INVALID_BIRTHDATE => 'Tanggal lahir di dalam NIK bukan tanggal yang valid.',
            Nik::ZERO_SERIAL => 'Nomor urut di akhir NIK adalah 0000.',
            Nik::BIRTHDATE_MISMATCH => 'Tanggal lahir tidak sesuai dengan yang tertulis di NIK.',
            Nik::SEX_MISMATCH => 'Jenis kelamin tidak sesuai dengan yang tertulis di NIK.',
            default => 'NIK perlu diperiksa.',
        });
    }
}
