<?php

namespace App\Http\Requests\API\V1\Staff\Programs;

use App\Http\Requests\Admin\UpdateGrantRequest as AdminUpdateGrantRequest;
use App\Http\Requests\API\V1\Staff\Programs\Concerns\AcceptsRequirementTreeAsJson;

/**
 * The admin page's rules for a grant, accepting JSON-native input: booleans for the flags
 * and an object for `validation_rules`.
 */
class UpdateGrantRequest extends AdminUpdateGrantRequest
{
    use AcceptsRequirementTreeAsJson;

    protected function prepareForValidation(): void
    {
        $this->normalizeJsonBooleans(['is_enabled', 'is_one_time']);

        if ($this->sentRequirementTreeAsObject('validation_rules', 'validation_rules_json')) {
            return;
        }

        parent::prepareForValidation();
    }
}
