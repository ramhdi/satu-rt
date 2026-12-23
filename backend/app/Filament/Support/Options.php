<?php

namespace App\Filament\Support;

use App\Enums\FamilyRelationship;
use App\Enums\LeaveReason;
use App\Enums\LegalAddress;
use App\Enums\LivingArrangement;
use App\Enums\MutationType;
use App\Enums\StayReason;
use App\Enums\UserRole;

/** Bahasa Indonesia labels for select boxes (UI strings live here, not in the enums' values). */
final class Options
{
    /** @return array<string, string> */
    public static function relationship(): array
    {
        return [
            FamilyRelationship::Head->value => 'Kepala keluarga', FamilyRelationship::Husband->value => 'Suami', FamilyRelationship::Wife->value => 'Istri',
            FamilyRelationship::Child->value => 'Anak', FamilyRelationship::ChildInLaw->value => 'Menantu', FamilyRelationship::Grandchild->value => 'Cucu',
            FamilyRelationship::Parent->value => 'Orang tua', FamilyRelationship::ParentInLaw->value => 'Mertua', FamilyRelationship::Relative->value => 'Famili lain',
            FamilyRelationship::Other->value => 'Lainnya', FamilyRelationship::DomesticWorker->value => 'Pembantu',
        ];
    }

    /** @return array<string, string> */
    public static function leaveReason(): array
    {
        return [
            LeaveReason::Death->value => 'Meninggal', LeaveReason::Marriage->value => 'Menikah', LeaveReason::Divorce->value => 'Cerai',
            LeaveReason::Moved->value => 'Pindah', LeaveReason::Split->value => 'Pisah KK', LeaveReason::Correction->value => 'Koreksi data', LeaveReason::Other->value => 'Lainnya',
        ];
    }

    /** @return array<string, string> */
    public static function legalAddress(): array
    {
        return [LegalAddress::InRt->value => 'Alamat KTP/KK di RT ini', LegalAddress::Elsewhere->value => 'Alamat KTP/KK di luar RT'];
    }

    /** @return array<string, string> */
    public static function livingArrangement(): array
    {
        return [
            LivingArrangement::OwnHome->value => 'Rumah sendiri', LivingArrangement::RentedHouse->value => 'Kontrak/sewa rumah', LivingArrangement::Boarding->value => 'Kos',
            LivingArrangement::WithRelatives->value => 'Menumpang keluarga', LivingArrangement::Other->value => 'Lainnya',
        ];
    }

    /** @return array<string, string> */
    public static function stayReason(): array
    {
        return [StayReason::Study->value => 'Belajar', StayReason::Work->value => 'Bekerja', StayReason::Family->value => 'Keluarga', StayReason::Other->value => 'Lainnya'];
    }

    /** @return array<string, string> */
    public static function mutationType(): array
    {
        $options = [];
        foreach (MutationType::cases() as $type) {
            $options[$type->value] = $type->label();
        }

        return $options;
    }

    /** @return array<string, string> */
    public static function role(): array
    {
        return [UserRole::Superuser->value => 'Superuser', UserRole::Head->value => 'Ketua RT', UserRole::Secretary->value => 'Sekretaris', UserRole::Treasurer->value => 'Bendahara'];
    }
}
