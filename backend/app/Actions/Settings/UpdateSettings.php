<?php

namespace App\Actions\Settings;

use App\Models\Mutation;
use App\Models\Setting;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Edits the RT identity (spec §6.3). The go-live date decides which mutations count as the opening
 * population, so it is frozen once any (non-voided) mutation exists.
 */
final class UpdateSettings
{
    /**
     * @param  array<string, mixed>  $data  rt_number, rw_number, village, district, city, province, postal_code, rt_head_name, rw_head_name, go_live_date
     */
    public function execute(array $data): Setting
    {
        $valid = Validator::make($data, [
            'rt_number' => ['sometimes', 'nullable', 'string', 'max:10'],
            'rw_number' => ['sometimes', 'nullable', 'string', 'max:10'],
            'village' => ['sometimes', 'nullable', 'string', 'max:100'],
            'district' => ['sometimes', 'nullable', 'string', 'max:100'],
            'city' => ['sometimes', 'nullable', 'string', 'max:100'],
            'province' => ['sometimes', 'nullable', 'string', 'max:100'],
            'postal_code' => ['sometimes', 'nullable', 'string', 'max:10'],
            'rt_head_name' => ['sometimes', 'nullable', 'string', 'max:150'],
            'rw_head_name' => ['sometimes', 'nullable', 'string', 'max:150'],
            'go_live_date' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
        ])->validate();

        return DB::transaction(function () use ($valid): Setting {
            $settings = Setting::query()->whereKey(Setting::SINGLETON_ID)->lockForUpdate()->firstOr(fn () => Setting::current());
            $settings->fill($valid);

            if ($settings->isDirty('go_live_date') && Mutation::query()->whereNull('voided_at')->exists()) {
                throw ValidationException::withMessages(['go_live_date' => 'Tanggal mulai pemakaian tidak bisa diubah setelah ada mutasi.']);
            }

            $settings->save();

            return $settings;
        });
    }
}
