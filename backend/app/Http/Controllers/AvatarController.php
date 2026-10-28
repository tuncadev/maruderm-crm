<?php

namespace App\Http\Controllers;

use App\Http\Resources\StaffUserResource;
use App\ManageStaffUsers;
use App\Models\User;
use App\RoleName;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class AvatarController extends Controller
{
    public function show(Request $request, User $user): BinaryFileResponse
    {
        $actor = $request->user();
        abort_unless($actor->id === $user->id || $actor->hasRole(RoleName::Root)
            || $actor->teams()->whereIn('teams.id', $user->teams()->select('teams.id'))->exists(), 404);
        abort_unless($user->avatar_path && str_starts_with($user->avatar_path, 'avatars/'.$user->id.'/')
            && Storage::disk('local')->exists($user->avatar_path), 404);

        return response()->file(Storage::disk('local')->path($user->avatar_path), [
            'Content-Type' => 'image/png', 'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; sandbox", 'Cache-Control' => 'no-store, private',
        ]);
    }

    public function store(Request $request, ManageStaffUsers $manager): JsonResponse
    {
        $request->validate(['avatar' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048', 'dimensions:max_width=2048,max_height=2048']]);
        abort_unless(extension_loaded('gd'), 503);
        $image = @imagecreatefromstring($request->file('avatar')->get());
        abort_unless($image, 422);
        $ratio = min(1, 512 / max(imagesx($image), imagesy($image)));
        $canvas = imagecreatetruecolor(max(1, (int) (imagesx($image) * $ratio)), max(1, (int) (imagesy($image) * $ratio)));
        imagealphablending($canvas, false);
        imagesavealpha($canvas, true);
        imagefill($canvas, 0, 0, imagecolorallocatealpha($canvas, 0, 0, 0, 127));
        imagecopyresampled($canvas, $image, 0, 0, 0, 0, imagesx($canvas), imagesy($canvas), imagesx($image), imagesy($image));
        ob_start();
        imagepng($canvas);
        $contents = ob_get_clean();
        imagedestroy($image);
        imagedestroy($canvas);
        $user = $request->user();
        $path = 'avatars/'.$user->id.'/'.Str::uuid().'.png';
        abort_unless(Storage::disk('local')->put($path, $contents, ['visibility' => 'private']), 500);
        $previous = $user->avatar_path;
        try {
            $user->avatar_path = $path;
            $user->save();
        } catch (\Throwable $error) {
            Storage::disk('local')->delete($path);
            throw $error;
        }
        if ($previous && str_starts_with($previous, 'avatars/'.$user->id.'/')) {
            Storage::disk('local')->delete($previous);
        }
        $manager->event($user, $user, 'avatar_updated');

        return response()->json((new StaffUserResource($user))->resolve());
    }

    public function destroy(Request $request, ManageStaffUsers $manager): JsonResponse
    {
        $user = $request->user();
        $previous = $user->avatar_path;
        $user->avatar_path = null;
        $user->save();
        if ($previous && str_starts_with($previous, 'avatars/'.$user->id.'/')) {
            Storage::disk('local')->delete($previous);
        }
        $manager->event($user, $user, 'avatar_removed');

        return response()->json((new StaffUserResource($user))->resolve());
    }
}
