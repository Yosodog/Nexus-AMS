<?php

namespace App\Http\Requests\API\V1\Staff\Programs;

use App\Http\Requests\Admin\UpdateCityGrantRequest as AdminUpdateCityGrantRequest;
use App\Http\Requests\API\V1\Staff\Programs\Concerns\AcceptsRequirementTreeAsJson;

/**
 * The admin page's rules for a city grant, accepting `requirements` as a JSON object.
 */
class UpdateCityGrantRequest extends AdminUpdateCityGrantRequest
{
    use AcceptsRequirementTreeAsJson;

    protected function prepareForValidation(): void
    {
        if ($this->sentRequirementTreeAsObject('requirements', 'requirements_json')) {
            return;
        }

        parent::prepareForValidation();
    }
}
