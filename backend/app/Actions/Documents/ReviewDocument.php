<?php

namespace App\Actions\Documents;

/**
 * "What would happen?" for the review screen (spec §7 step 5): matching, differences with their
 * defaults, KK member list as matched / new / missing. Writes nothing.
 */
final class ReviewDocument
{
    /**
     * @param  array<string, mixed>  $input  the document as in ApplyDocument, without the user's decisions
     * @return array<string, mixed>
     */
    public function execute(array $input): array
    {
        return (new PlanDocument)->build($input)->toArray();
    }
}
