<?php

namespace App\Support\Documents;

/** Bahasa Indonesia names of document fields, for review screens and error messages. */
final class FieldLabels
{
    private const LABELS = [
        'nik' => 'NIK',
        'full_name' => 'Nama lengkap',
        'birth_place' => 'Tempat lahir',
        'birth_date' => 'Tanggal lahir',
        'sex' => 'Jenis kelamin',
        'religion' => 'Agama',
        'belief_organization' => 'Organisasi kepercayaan',
        'blood_type' => 'Golongan darah',
        'marital_status' => 'Status perkawinan',
        'marital_status_date' => 'Tanggal perkawinan/perceraian',
        'education' => 'Pendidikan',
        'occupation' => 'Pekerjaan',
        'nationality' => 'Kewarganegaraan',
        'passport_number' => 'No. paspor',
        'kitap_number' => 'No. KITAP',
        'birth_certificate_number' => 'No. akta kelahiran',
        'father_name' => 'Nama ayah',
        'mother_name' => 'Nama ibu',
        'id_card_address' => 'Alamat KTP',
        'head_name' => 'Kepala keluarga',
        'address' => 'Alamat',
        'rt' => 'RT',
        'rw' => 'RW',
        'village' => 'Desa/Kelurahan',
        'district' => 'Kecamatan',
        'city' => 'Kabupaten/Kota',
        'province' => 'Provinsi',
        'postal_code' => 'Kode pos',
    ];

    public static function of(string $field): string
    {
        return self::LABELS[$field] ?? $field;
    }
}
