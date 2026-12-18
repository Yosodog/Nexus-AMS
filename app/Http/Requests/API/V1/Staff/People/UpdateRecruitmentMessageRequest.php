<?php

namespace App\Http\Requests\API\V1\Staff\People;

use App\Http\Requests\Admin\UpdateRecruitmentMessageRequest as AdminUpdateRecruitmentMessageRequest;

/**
 * Same authorization, rules and messages as the admin form. The only difference is how a missing
 * `is_active` is read: an HTML checkbox that is left out means "off", but an API client that
 * leaves the field out has not asked to pause the message, so the current state is kept.
 */
class UpdateRecruitmentMessageRequest extends AdminUpdateRecruitmentMessageRequest
{
    public function activeState(bool $current): bool
    {
        return $this->has('is_active') ? $this->boolean('is_active') : $current;
    }
}
