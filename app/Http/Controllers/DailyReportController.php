<?php
namespace App\Http\Controllers;
use App\Models\DailyReport;
use App\Models\DailyReportAssignment;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
class DailyReportController extends Controller {
    private function assignment(bool $required = true, ?User $user = null): ?DailyReportAssignment
    {
        $user ??= auth()->user();
        abort_unless($user->canAccessDailyReports(), 403, 'Laporan harian tersedia untuk PPPK-PW instansi internal BPSDM.');
        $assignment = $user->dailyReportAssignment()->where('is_active', true)
            ->where('institution_id', $user->institution_id)
            ->with(['supervisor', 'institution'])->first();

        abort_if($required && !$assignment, 403, 'Anda tidak memiliki penugasan laporan harian PPPK-PW aktif.');

        return $assignment;
    }

    public function index(Request $request)
    {
        $a = $this->assignment(required: false);
        if (!$a) {
            return view('daily-reports.index', ['a' => null, 'canStartReporting' => !auth()->user()->dailyReportAssignment()->exists()]);
        }

        $month = $request->input('month', today()->format('Y-m'));
        if (!is_string($month) || !preg_match('/^\d{4}-(0[1-9]|1[0-2])$/D', $month)) {
            $month = today()->format('Y-m');
        }

        $reports = $a->reports()->withCount('items')
            ->whereYear('report_date', substr($month, 0, 4))
            ->whereMonth('report_date', substr($month, 5, 2))
            ->latest('report_date')->paginate(15)->withQueryString();

        return view('daily-reports.index', compact('a', 'reports', 'month'));
    }

    public function edit(?DailyReport $report = null)
    {
        $a = $this->assignment(required: false);
        if ($report?->exists) {
            abort_unless($a && $report->assignment_id === $a->id, 403);
            $report->load('items');
        } else {
            $report = null;
            abort_if(!$a && auth()->user()->dailyReportAssignment()->exists(), 403, 'Penugasan laporan harian belum aktif.');
        }

        $reportedDates = $a
            ? $a->reports()->pluck('report_date')->map(fn ($date) => $date->format('Y-m-d'))->all()
            : [];

        return view('daily-reports.form', compact('report', 'reportedDates'));
    }

    public function store(Request $request)
    {
        abort_unless($request->user()->canAccessDailyReports(), 403);
        $data = $request->validate([
            'report_date' => 'required|date_format:Y-m-d',
            'items' => 'required|array|min:1',
            'items.*.start_time' => 'required|date_format:H:i',
            'items.*.end_time' => 'required|date_format:H:i|after:items.*.start_time',
            'items.*.activity' => 'required|string|max:3000',
            'items.*.output' => 'required|string|max:3000',
        ]);

        $assignment = DB::transaction(function () use ($request, $data) {
            $user = User::lockForUpdate()->findOrFail($request->user()->id);
            $assignment = $this->assignment(required: false, user: $user);
            if (!$assignment) {
                abort_if($user->dailyReportAssignment()->exists(), 403, 'Penugasan laporan harian belum aktif.');
                $assignment = $user->createDailyReportAssignment($user->id);
            }

            $report = $assignment->reports()->updateOrCreate(['report_date' => $data['report_date']], [
                'employee_note' => null, 'status' => 'saved', 'submitted_at' => now(),
                'supervisor_note' => null, 'reviewed_at' => null, 'reviewed_by' => null,
            ]);
            $report->items()->delete();
            foreach ($data['items'] as $index => $item) {
                $report->items()->create($item + ['obstacle' => null, 'follow_up' => null, 'sort_order' => $index]);
            }

            return $assignment;
        });

        return to_route('daily-reports.index', ['month' => substr($data['report_date'], 0, 7)])->with('success', $assignment->supervisor_user_id
            ? 'Laporan harian berhasil disimpan dan dapat dipantau oleh Kasubag.'
            : 'Laporan harian berhasil disimpan. Kasubag dapat ditetapkan melalui Kelola PPPK-PW.');
    }

 public function show(DailyReport $report){$a=$this->assignment();abort_unless($report->assignment_id===$a->id,403);$report->load(['items','reviewer']);return view('daily-reports.show',compact('a','report'));}
 public function monthlyPdf(Request $r){$a=$this->assignment();$d=$r->validate(['month'=>'required|date_format:Y-m']);$month=\Carbon\Carbon::createFromFormat('Y-m',$d['month'])->startOfMonth();$reports=$a->reports()->with('items')->whereYear('report_date',$month->year)->whereMonth('report_date',$month->month)->orderBy('report_date')->get();if($reports->isEmpty())return back()->with('error','Belum ada laporan pada bulan yang dipilih.');return Pdf::loadView('daily-reports.monthly-pdf',compact('a','reports','month'))->setPaper('a4','portrait')->download('Laporan-Bulanan-'.($a->user->nip_nik?:$a->user->id).'-'.$month->format('Y-m').'.pdf');}
}
