<?php

namespace App\Support\Documents;

use App\Enums\DocumentType;
use App\Enums\FamilyRelationship;
use App\Enums\LeaveReason;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Shape of a reviewed document as sent by a client (spec §6.4, §7, §10). Only the structure is
 * checked here; the values of person and card fields are validated by PersonRules / FamilyCardRules
 * once it is known whether the record is new.
 *
 * ```
 * document_type  ktp|kk|kia          issued_on  received_on
 * person   (ktp, kia)  one subject   members (kk)  list of subjects   card (kk, kia)
 * departures (kk)  [{person_id, action: leave|keep, reason, left_on, mutation}]
 *
 * subject: person_id | create_new, fields{}, choices{field: new|keep}, address{rt,rw,village} (hint),
 *          resident{...RegisterResident fields, mutation{}}, relationship, sequence, joined_on,
 *          leave_previous{reason, left_on}
 * card:    fields{}, choices{}, is_partial
 * ```
 */
final class DocumentPayload
{
    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public static function validate(array $input): array
    {
        $rules = [
            'document_type' => ['required', Rule::enum(DocumentType::class)],
            'issued_on' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'received_on' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'person' => ['required_if:document_type,ktp,kia', 'prohibited_if:document_type,kk', 'array'],
            'members' => ['required_if:document_type,kk', 'prohibited_unless:document_type,kk', 'array', 'min:1', 'max:40'],
            'card' => ['required_if:document_type,kk', 'prohibited_if:document_type,ktp', 'nullable', 'array'],
            'card.fields' => ['required_with:card', 'array'],
            'card.fields.family_card_number' => ['required_if:document_type,kk', 'nullable', 'regex:/^[0-9]{16}$/'],
            'card.choices' => ['sometimes', 'array'],
            'card.choices.*' => ['in:new,keep'],
            'card.is_partial' => ['sometimes', 'boolean'],
            'departures' => ['sometimes', 'prohibited_unless:document_type,kk', 'array'],
            'departures.*.person_id' => ['required', 'uuid', 'distinct'],
            'departures.*.action' => ['required', 'in:leave,keep'],
            'departures.*.reason' => ['required_if:departures.*.action,leave', Rule::enum(LeaveReason::class)],
            'departures.*.left_on' => ['required_if:departures.*.action,leave', 'date_format:Y-m-d', 'before_or_equal:today'],
            'departures.*.mutation' => ['sometimes', 'nullable', 'array'],
        ];

        foreach (['person', 'members.*'] as $prefix) {
            $rules += [
                "{$prefix}.person_id" => ['sometimes', 'nullable', 'uuid'],
                "{$prefix}.create_new" => ['sometimes', 'boolean'],
                "{$prefix}.fields" => [$prefix === 'person' ? 'required_with:person' : 'required', 'array'],
                "{$prefix}.choices" => ['sometimes', 'array'],
                "{$prefix}.choices.*" => ['in:new,keep'],
                "{$prefix}.address" => ['sometimes', 'nullable', 'array'],
                "{$prefix}.resident" => ['sometimes', 'nullable', 'array'],
                "{$prefix}.relationship" => ['sometimes', 'nullable', Rule::enum(FamilyRelationship::class)],
                "{$prefix}.sequence" => ['sometimes', 'nullable', 'integer', 'between:1,99'],
                "{$prefix}.joined_on" => ['sometimes', 'nullable', 'date_format:Y-m-d'],
                "{$prefix}.leave_previous" => ['sometimes', 'nullable', 'array'],
                "{$prefix}.leave_previous.reason" => ['required_with:'.$prefix.'.leave_previous', Rule::enum(LeaveReason::class)],
                "{$prefix}.leave_previous.left_on" => ['required_with:'.$prefix.'.leave_previous', 'date_format:Y-m-d', 'before_or_equal:today'],
            ];
        }

        $valid = Validator::make($input, $rules, [
            'card.fields.family_card_number.required_if' => 'Nomor KK wajib ada pada dokumen KK.',
            'card.fields.family_card_number.regex' => 'Nomor KK harus 16 digit angka.',
            'issued_on.before_or_equal' => 'Tanggal terbit tidak boleh di masa depan.',
        ])->validate();

        // `validated()` keeps only the nested keys that have a rule; the card's printed fields are checked later.
        if (isset($valid['card'])) {
            $valid['card']['fields'] = $input['card']['fields'];
        }

        $valid['received_on'] ??= now()->toDateString();

        return $valid;
    }
}
