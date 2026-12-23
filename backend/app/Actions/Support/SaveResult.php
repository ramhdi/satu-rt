<?php

namespace App\Actions\Support;

use App\Support\Warning;
use Illuminate\Database\Eloquent\Model;

/**
 * What a save Action returns: the saved record plus warnings that did not block the save.
 *
 * @template TModel of Model
 */
final readonly class SaveResult
{
    /**
     * @param  TModel  $model
     * @param  list<Warning>  $warnings
     */
    public function __construct(public Model $model, public array $warnings = []) {}
}
