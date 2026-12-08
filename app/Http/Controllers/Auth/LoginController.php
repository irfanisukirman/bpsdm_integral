<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Foundation\Auth\AuthenticatesUsers;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Str; 
use App\Models\User;
use App\Models\LearningOrganizer;
use App\Models\Training;
use App\Models\LoginHelpSetting;
use Laravel\Socialite\Facades\Socialite; 
use Illuminate\Support\Facades\Auth; // Penting untuk Auth::login
use Illuminate\Http\Request;

class LoginController extends Controller implements HasMiddleware
{
    /*
    |--------------------------------------------------------------------------
    | Login Controller
    |--------------------------------------------------------------------------
    |
    | Controller ini menangani otentikasi pengguna untuk aplikasi dan
    | mengarahkan mereka ke layar beranda. Controller ini menggunakan trait
    | untuk menyediakan fungsionalitasnya secara efisien.
    |
    */

    use AuthenticatesUsers;

    /**
     * Tentukan field username yang digunakan untuk login (Default: email).
     */
    public function username()
    {
        return 'username';
    }

    /**
     * Ke mana pengguna diarahkan setelah login.
     */
    protected $redirectTo = '/dashboard';

    /**
     * Pengaturan Middleware untuk Controller ini (Laravel 11/12 Style).
     */
    public static function middleware(): array
    {
        return [
            new Middleware('guest', except: ['logout']),
        ];
    }

    public function showLoginForm(Request $request)
    {
        $portal = $this->loginPortal($request);
        $programToken = $request->query('program');
        if ($portal && is_string($programToken) && Str::isUuid($programToken)
            && $portal->trainings()->visibleInCatalog()->where('proper_uid', $programToken)
                ->whereIn('program_space', array_keys(Training::PROGRAM_SPACES))
                ->whereIn('registration_mode', ['public', 'approval'])->exists()) {
            $request->session()->put('url.intended', route('participant.program-registration', $programToken));
        }

        return view('auth.login', ['loginHelp' => LoginHelpSetting::current(), 'portal' => $portal]);
    }

    private function loginPortal(Request $request): ?LearningOrganizer
    {
        $slug = $request->query('portal');

        return is_string($slug) && strlen($slug) <= 140
            ? LearningOrganizer::where('portal_slug', $slug)->where('portal_active', true)->first()
            : null;
    }

    protected function attemptLogin(Request $request)
    {
        $identity = trim((string) $request->input($this->username()));
        $administrativeRoles = ['superadmin', 'admin_bidang', 'admin_aset', 'pengelola_magang', 'resepsionis', 'pengelola_keuangan', 'manajemen_mutu', 'kasubag_pppk_pw', 'evaluator'];

        $user = User::where(function ($query) use ($identity, $administrativeRoles) {
                $query->where(function ($admin) use ($identity, $administrativeRoles) {
                    $admin->whereIn('role', $administrativeRoles)->where('username', $identity);
                })->orWhere(function ($assigned) use ($identity, $administrativeRoles) {
                    $assigned->whereHas('roleAssignments', fn ($roles) => $roles->whereIn('role', $administrativeRoles))->where('username', $identity);
                })->orWhere(function ($public) use ($identity, $administrativeRoles) {
                    $public->whereNotIn('role', $administrativeRoles)->where('nip_nik', $identity);
                })->orWhere(function ($legacy) use ($identity, $administrativeRoles) {
                    $legacy->whereNotIn('role', $administrativeRoles)->whereNull('nip_nik')->where('username', $identity);
                });
            })->first();

        if (!$user) return false;

        return Auth::attempt([
            'username' => $user->username,
            'password' => $request->input('password'),
        ], $request->boolean('remember'));
    }
    protected function authenticated(Request $request, $user)
    {
        $request->session()->put('auth.login_portal_id', $this->loginPortal($request)?->id);

        if ($user->role === 'evaluator') return redirect()->route('post-evaluation.index');
        if ($user->role === 'intern' && $user->user_type_status !== 'approved') {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
            $message = $user->user_type_status === 'rejected'
                ? 'Pendaftaran magang Anda ditolak. Silakan hubungi pengelola.'
                : 'Akun magang masih menunggu persetujuan pengelola.';
            return redirect()->route('login')->with('error', $message);
        }
        if ($user->role === 'participant' && ($user->must_complete_profile || $user->must_change_password)) return redirect()->route('participant.profile.complete');
        if ($user->role === 'intern') return redirect()->route('internships.dashboard');
        if ($user->role === 'resepsionis') return redirect()->route('guest-book.index');
        if ($user->role === 'pengelola_magang') return redirect()->route('internships.index');
        if ($user->role === 'manajemen_mutu') return redirect()->route('quality-management.index');
        if ($user->role === 'kasubag_pppk_pw') return redirect()->route('daily-report-management.reports');
    }

    /**
     * Redirect ke Google OAuth.
     */
    public function redirectToGoogle(Request $request) {
        $request->session()->put('auth.google_portal_id', $this->loginPortal($request)?->id);

        return Socialite::driver('google')->redirect();
    }

    /**
     * Handle Callback dari Google.
     */
    public function handleGoogleCallback(Request $request) {
        $portalId = $request->session()->pull('auth.google_portal_id');
        try {
            $user = Socialite::driver('google')->user();
            
            // Cari user berdasarkan google_id atau email (username)
            $finduser = User::where('google_id', $user->id)
                            ->orWhere('username', $user->email)
                            ->first();

            if($finduser){
                // Jika user ditemukan, langsung login
                Auth::login($finduser);
                
                // Jika sudah login tapi google_id masih kosong (user lama login google pertama kali)
                if(empty($finduser->google_id)){
                    $finduser->update([
                        'google_id' => $user->id,
                        'avatar' => $user->avatar
                    ]);
                }
            } else {
                // Jika user baru, buat akun dengan role participant
                $newUser = User::create([
                    'name' => $user->name,
                    'username' => $user->email,
                    'google_id'=> $user->id,
                    'avatar' => $user->avatar,
                    'role' => 'participant',
                    'bidang'    => null,
                    'password' => bcrypt(Str::random(16))
                ]);
                Auth::login($newUser);
            }

            $request->session()->put('auth.login_portal_id', $portalId);

            $assignment = \App\Models\DailyReportAssignment::whereRaw('LOWER(employee_email) = ?', [strtolower((string) $user->email)])->first();
            if ($assignment && ! $assignment->user_id) {
                $internal = $assignment->institution;
                $status = \App\Models\EmploymentStatus::where('code', 'PPPK-PW')->first();
                Auth::user()->update(['institution_id'=>$internal->id,'instansi'=>$internal->name,'employment_status_id'=>$status?->id,'status_kepegawaian'=>$status?->name ?: 'PPPK-PW']);
                $assignment->update(['user_id' => Auth::id()]);
            }

            // LOGIKA PROBIS: Cek jika NIP atau Gender masih kosong
            // Jika kosong, wajib ke halaman lengkapi profil sebelum ke dashboard
            if (Auth::user()->role === 'participant' && (empty(Auth::user()->nip_nik) || empty(Auth::user()->gender))) {
                return redirect()->route('participant.profile.complete');
            }
            if (Auth::user()->role === 'kasubag_pppk_pw') {
                return redirect()->route('daily-report-management.reports');
            }
            return redirect()->intended($this->redirectTo);

        } catch (\Exception $e) {
            // Log error untuk debug jika diperlukan: \Log::error($e->getMessage());
            //dd($e->getMessage()); 
            $portal = $portalId ? LearningOrganizer::where('portal_active', true)->find($portalId) : null;
            return to_route('login', $portal ? ['portal' => $portal->portal_slug] : [])
                ->with('error', 'Gagal login via Google. Silakan coba lagi.');
        }
    }

    public function logout(Request $request)
    {
        $portalId = $request->session()->get('auth.login_portal_id');
        $this->guard()->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        $portal = $portalId ? LearningOrganizer::where('portal_active', true)->find($portalId) : null;

        return $portal ? to_route('organizer.portal', $portal->portal_slug) : to_route('landing');
    }
}
