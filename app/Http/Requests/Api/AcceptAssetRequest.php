<?php

namespace App\Http\Requests\Api;

/** POST /api/my-assets/assignments/{id}/accept — accept an asset assigned to me. */
class AcceptAssetRequest extends MobileApiRequest
{
    public function rules(): array
    {
        return ['note' => 'nullable|string|max:1000'];
    }
}
