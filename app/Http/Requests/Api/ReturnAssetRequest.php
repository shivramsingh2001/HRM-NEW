<?php

namespace App\Http\Requests\Api;

/** POST /api/my-assets/assignments/{id}/return — hand back an asset I hold. Same rules as the web return form. */
class ReturnAssetRequest extends MobileApiRequest
{
    public function rules(): array
    {
        return [
            'return_condition' => 'nullable|in:new,good,fair,poor,damaged',
            'remarks' => 'nullable|string|max:1000',
        ];
    }
}
