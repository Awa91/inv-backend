<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\UpdateUserSettingRequest;
use App\Http\Resources\Api\UserSettingResource;
use App\Models\User;
use App\Models\UserSetting;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class UserSettingController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        $setting = $this->resolveSetting($request->user());

        return (new UserSettingResource($setting))
            ->response()
            ->setStatusCode(200);
    }

    public function update(UpdateUserSettingRequest $request): UserSettingResource
    {
        $user = $request->user();
        $validated = $request->validated();
        $disk = Storage::disk('public');

        $setting = DB::transaction(function () use ($user, $validated, $request, $disk) {
            $setting = $this->resolveSetting($user);

            $payload = collect($validated)->except([
                'logo',
                'signature',
                'remove_logo',
                'remove_signature',
            ])->all();

            if ($request->boolean('remove_logo')) {
                $this->deleteMediaVariants($disk, $user->id, 'logo', $setting->logo_path);
                $payload['logo_path'] = null;
            } elseif ($request->hasFile('logo')) {
                $this->deleteMediaVariants($disk, $user->id, 'logo', $setting->logo_path);
                $ext = strtolower($request->file('logo')->extension() ?: 'png');
                $payload['logo_path'] = $request->file('logo')->storeAs(
                    "settings/{$user->id}",
                    "logo.{$ext}",
                    'public'
                );
            }

            if ($request->boolean('remove_signature')) {
                $this->deleteMediaVariants($disk, $user->id, 'signature', $setting->signature_path);
                $payload['signature_path'] = null;
            } elseif ($request->hasFile('signature')) {
                $this->deleteMediaVariants($disk, $user->id, 'signature', $setting->signature_path);
                $ext = strtolower($request->file('signature')->extension() ?: 'png');
                $payload['signature_path'] = $request->file('signature')->storeAs(
                    "settings/{$user->id}",
                    "signature.{$ext}",
                    'public'
                );
            }

            $setting->fill($payload)->save();

            return $setting->fresh();
        });

        return new UserSettingResource($setting);
    }

    private function resolveSetting(User $user): UserSetting
    {
        return UserSetting::firstOrCreate(
            ['user_id' => $user->id],
            [
                'company_name' => $user->profile?->company_name,
                'theme' => 'system',
                'brand_color' => '#10B981',
                'currency' => 'NGN',
                'locale' => 'en',
            ]
        );
    }

    private function deleteMediaVariants(
        Filesystem $disk,
        int $userId,
        string $prefix,
        ?string $currentPath
    ): void {
        if ($currentPath && $disk->exists($currentPath)) {
            $disk->delete($currentPath);
        }

        $dir = "settings/{$userId}";
        if (! $disk->exists($dir)) {
            return;
        }

        foreach ($disk->files($dir) as $file) {
            $basename = pathinfo($file, PATHINFO_FILENAME);
            if ($basename === $prefix) {
                $disk->delete($file);
            }
        }
    }
}