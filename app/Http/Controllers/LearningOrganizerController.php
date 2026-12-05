<?php

namespace App\Http\Controllers;

use App\Models\LearningOrganizer;
use App\Models\Training;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class LearningOrganizerController extends Controller
{
    public function index(Request $request)
    {
        $this->authorizeManagement($request);

        return $this->organizerPage();
    }

    public function edit(Request $request, LearningOrganizer $organizer)
    {
        $this->authorizeManagement($request);

        return $this->organizerPage($organizer);
    }

    public function store(Request $request)
    {
        $this->authorizeManagement($request);
        $this->save($request, new LearningOrganizer);

        return to_route('learning-organizers.index')->with('success', 'Penyelenggara berhasil ditambahkan.');
    }

    public function update(Request $request, LearningOrganizer $organizer)
    {
        $this->authorizeManagement($request);
        $this->save($request, $organizer);

        return to_route('learning-organizers.index')->with('success', 'Penyelenggara berhasil diperbarui.');
    }

    public function destroy(Request $request, LearningOrganizer $organizer)
    {
        $this->authorizeManagement($request);
        $logo = DB::transaction(function () use ($organizer) {
            $locked = LearningOrganizer::lockForUpdate()->findOrFail($organizer->id);
            $locked->delete();

            return $locked->logo_path;
        });
        if ($logo) {
            Storage::disk('public')->delete($logo);
        }

        return to_route('learning-organizers.index')->with('success', 'Penyelenggara berhasil dihapus.');
    }

    private function organizerPage(?LearningOrganizer $organizer = null)
    {
        $organizers = LearningOrganizer::orderBy('name')->orderBy('id')->paginate(15);

        return view('learning-organizers.index', compact('organizers', 'organizer'));
    }

    private function save(Request $request, LearningOrganizer $organizer): void
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'type' => ['required', Rule::in(array_keys(LearningOrganizer::TYPES))],
            'platform' => ['required', Rule::in(array_keys(Training::PROGRAM_SPACES))],
            'logo' => ['nullable', 'image', 'mimes:jpeg,jpg,png,webp', 'max:2048'],
            'description' => ['nullable', 'string', 'max:5000'],
        ]);
        $newLogo = null;
        if ($request->hasFile('logo')) {
            $newLogo = $request->file('logo')->store('learning-organizers', 'public');
            if (!$newLogo) {
                throw ValidationException::withMessages(['logo' => 'Logo gagal disimpan. Silakan coba kembali.']);
            }
            $data['logo_path'] = $newLogo;
        }
        unset($data['logo']);

        try {
            $oldLogo = DB::transaction(function () use ($organizer, $data) {
                $record = $organizer->exists ? LearningOrganizer::lockForUpdate()->findOrFail($organizer->id) : $organizer;
                $oldLogo = $record->logo_path;
                $record->fill($data)->save();

                return $oldLogo;
            });
        } catch (\Throwable $exception) {
            if ($newLogo) {
                Storage::disk('public')->delete($newLogo);
            }
            throw $exception;
        }
        if ($oldLogo && $newLogo) {
            Storage::disk('public')->delete($oldLogo);
        }
    }

    private function authorizeManagement(Request $request): void
    {
        abort_unless(in_array($request->user()->role, ['superadmin', 'admin_bidang'], true), 403);
    }
}
