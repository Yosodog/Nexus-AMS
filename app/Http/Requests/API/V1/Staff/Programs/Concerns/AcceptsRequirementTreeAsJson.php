<?php

namespace App\Http\Requests\API\V1\Staff\Programs\Concerns;

/**
 * The admin forms post requirement trees as a JSON string in a hidden field. API callers may
 * send the tree as a JSON object instead; it is validated by the same rule either way.
 */
trait AcceptsRequirementTreeAsJson
{
    /**
     * @param  string  $treeField  The validated field, e.g. `requirements`.
     * @param  string  $jsonField  The admin form's JSON-string field, e.g. `requirements_json`.
     */
    protected function sentRequirementTreeAsObject(string $treeField, string $jsonField): bool
    {
        return ! $this->exists($jsonField) && $this->input($treeField) !== null;
    }

    /**
     * The admin forms' checkbox rules only know string values, so JSON booleans are rewritten to match.
     *
     * @param  list<string>  $fields
     */
    protected function normalizeJsonBooleans(array $fields): void
    {
        $normalized = [];

        foreach ($fields as $field) {
            if (is_bool($this->input($field))) {
                $normalized[$field] = $this->input($field) ? '1' : '0';
            }
        }

        $this->merge($normalized);
    }
}
