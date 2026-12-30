<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class ProfileController extends Controller
{
    public function edit()
    {
        return view('profile.edit', [
            'user' => Auth::user()
        ]);
    }

    public function update(Request $request)
    {
        $user = Auth::user();

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255', 'regex:/^[a-zA-Z\s]+$/'],
            'email' => [
                'required',
                'string',
                'email',
                'max:255',
                Rule::unique('users')->ignore($user->id),
            ],
            'photo' => ['nullable', 'image', 'mimes:jpeg,png,jpg,gif,webp', 'max:2048'],
        ], [
            'name.regex' => 'Nama hanya boleh mengandung huruf dan spasi.',
            'photo.max' => 'Ukuran foto maksimal 2MB.',
            'photo.mimes' => 'Foto harus berformat JPEG, PNG, JPG, GIF, atau WEBP.',
            'photo.image' => 'File yang diupload harus berupa gambar.',
        ]);

        if ($request->hasFile('photo')) {
            $file = $request->file('photo');

            $extension = $file->getClientOriginalExtension();
            $fileName = 'profile_' . $user->id . '_' . time() . '.' . $extension;

            if ($user->photo) {
                $oldPath = 'profile-photos/' . $user->photo;
                if (Storage::disk('public')->exists($oldPath)) {
                    Storage::disk('public')->delete($oldPath);
                }
            }

            $file->storeAs('profile-photos', $fileName, 'public');

            $validated['photo'] = $fileName;
        }

        $user->update($validated);

        return back()->with('success', 'Profil berhasil diperbarui!');
    }

    public function updatePassword(Request $request)
    {
        $user = Auth::user();

        $validated = $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => [
                'required',
                'string',
                'min:12',
                'confirmed',
                'regex:/[A-Z]/',
                'regex:/[a-z]/',
                'regex:/[0-9]/',
                'regex:/[@$!%*?&#]/',
            ],
        ], [
            'current_password.current_password' => 'Password saat ini salah.',
            'password.min' => 'Password minimal 12 karakter.',
            'password.confirmed' => 'Konfirmasi password tidak cocok.',
            'password.regex' => 'Password harus mengandung huruf besar, huruf kecil, angka, dan simbol (@$!%*?&#).',
        ]);

        $user->update([
            'password' => Hash::make($validated['password']),
        ]);

        return back()->with('success', 'Password berhasil diperbarui!');
    }

    public function deletePhoto()
    {
        $user = Auth::user();

        if ($user->photo) {
            $photoPath = 'profile-photos/' . $user->photo;
            if (Storage::disk('public')->exists($photoPath)) {
                Storage::disk('public')->delete($photoPath);
            }
            $user->update(['photo' => null]);
        }

        return back()->with('success', 'Foto profil berhasil dihapus!');
    }
}
