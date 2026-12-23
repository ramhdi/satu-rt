<?php

namespace App\Support\Reports;

/** Bahasa Indonesia names of enum values, for reports. Unknown values print as stored. */
final class Labels
{
    private const MAPS = [
        'sex' => ['male' => 'Laki-laki', 'female' => 'Perempuan'],
        'religion' => ['islam' => 'Islam', 'protestant' => 'Kristen Protestan', 'catholic' => 'Katolik', 'hindu' => 'Hindu', 'buddhist' => 'Buddha', 'confucian' => 'Khonghucu', 'other' => 'Kepercayaan/Lainnya'],
        'marital_status' => [
            'single' => 'Belum kawin', 'married_registered' => 'Kawin tercatat', 'married_unregistered' => 'Kawin belum tercatat',
            'divorced_registered' => 'Cerai hidup tercatat', 'divorced_unregistered' => 'Cerai hidup belum tercatat', 'widowed' => 'Cerai mati',
        ],
        'education' => [
            'none' => 'Tidak/belum sekolah', 'early_childhood' => 'PAUD/TK', 'primary_incomplete' => 'Belum tamat SD', 'primary' => 'SD', 'junior_high' => 'SMP',
            'senior_high' => 'SMA', 'diploma_1_2' => 'Diploma I/II', 'diploma_3' => 'Diploma III', 'diploma_4_bachelor' => 'Diploma IV/Strata I',
            'master' => 'Strata II', 'doctorate' => 'Strata III', 'other' => 'Lainnya',
        ],
        'legal_address' => ['in_rt' => 'Warga tetap (alamat KTP/KK di RT)', 'elsewhere' => 'Pendatang (alamat KTP/KK di luar RT)'],
        'living_arrangement' => ['own_home' => 'Rumah sendiri', 'rented_house' => 'Kontrak/sewa rumah', 'boarding' => 'Kos', 'with_relatives' => 'Menumpang keluarga', 'other' => 'Lainnya'],
        'relationship' => [
            'head' => 'Kepala keluarga', 'husband' => 'Suami', 'wife' => 'Istri', 'child' => 'Anak', 'child_in_law' => 'Menantu', 'grandchild' => 'Cucu',
            'parent' => 'Orang tua', 'parent_in_law' => 'Mertua', 'relative' => 'Famili lain', 'other' => 'Lainnya', 'domestic_worker' => 'Pembantu',
        ],
        'status' => ['active' => 'Aktif', 'moved_out' => 'Pindah keluar', 'deceased' => 'Meninggal'],
    ];

    public static function of(string $group, ?string $value): string
    {
        if ($value === null || $value === '') {
            return 'Tidak diketahui';
        }

        return self::MAPS[$group][$value] ?? $value;
    }

    /** @return array<string, string> */
    public static function all(string $group): array
    {
        return self::MAPS[$group] ?? [];
    }
}
