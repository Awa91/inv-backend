<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\UpdateProfileRequest;
use App\Http\Resources\UserProfileResource;
use App\Http\Resources\UserResource;
use App\Models\UserProfile;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProfileController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        $user = $request->user()->load('profile');

        return response()->json([
            'user' => new UserResource($user),
            'profile' => new UserProfileResource($user->profile),
        ]);
    }

    public function update(UpdateProfileRequest $request): JsonResponse
    {
        $user = $request->user();
        $validated = $request->validated();

        $profile = UserProfile::updateOrCreate(
            ['user_id' => $user->id],
            [
                'full_name' => $validated['full_name'],
                'phone' => $validated['phone'] ?? null,
                'company_name' => $validated['company_name'] ?? null,
                'avatar_url' => $validated['avatar_url'] ?? null,
                'archived_email' => $user->email,
            ]
        );

        // Keep auth display name synchronized with full_name
        $user->update(['name' => $validated['full_name']]);

        return response()->json([
            'message' => 'Profile updated successfully.',
            'profile' => new UserProfileResource($profile),
        ]);
    }
}
