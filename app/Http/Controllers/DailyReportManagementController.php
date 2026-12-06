<?php
namespace App\Http\Controllers;
use App\Models\DailyReport;
use App\Models\DailyReportAssignment;
use App\Models\EmploymentStatus;
use App\Models\Institution;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\IOFactory;
use ZipArchive;
class DailyReportManagementController extends Controller {
 private function allowed(){abort_unless(in_array(auth()->user()->role,['superadmin','kasubag_pppk_pw'],true),403);}
    public function index()
    {
        $this->allowed();
        $isAdmin = auth()->user()->role === 'superadmin';
        $assignments = DailyReportAssignment::with(['user', 'supervisor', 'institution'])->withCount('reports')
            ->when(!$isAdmin, fn ($query) => $query->where('supervisor_user_id', auth()->id()))
            ->latest()->paginate(15);
        $institution = Institution::where('is_internal_bpsdm', true)->first();
        $supervisors = $isAdmin ? User::withRoles(['kasubag_pppk_pw'])->orderBy('name')->get(['id', 'name']) : collect();
        $employees = $isAdmin
            ? $this->eligibleEmployees()->orderBy('name')->get(['id', 'name', 'jabatan'])
            : collect();

        return view('daily-report-management.index', compact('assignments', 'supervisors', 'institution', 'employees'));
    }

    private function eligibleEmployees(): Builder
    {
        return User::whereHas('institution', fn ($institution) => $institution->where('is_internal_bpsdm', true))
            ->where(fn ($query) => $query->whereHas('employmentStatus', fn ($status) => $status->where('code', 'PPPK-PW'))
                ->orWhere(fn ($legacy) => $legacy->whereNull('employment_status_id')
                    ->whereRaw('UPPER(TRIM(status_kepegawaian)) = ?', ['PPPK-PW'])));
    }

    public function assignSupervisor(Request $request)
    {
        abort_unless($request->user()->role === 'superadmin', 403);
        $all = $request->boolean('all_employees');
        $data = $request->validate([
            'all_employees' => ['sometimes', 'boolean'],
            'employee_ids' => [Rule::excludeIf($all), 'required', 'array', 'min:1'],
            'employee_ids.*' => [Rule::excludeIf($all), 'required', 'integer', 'distinct'],
            'supervisor_user_id' => ['required', 'integer', \App\Support\UserRoles::existsRule('kasubag_pppk_pw')],
        ], ['employee_ids.required' => 'Pilih pegawai atau centang Semua PPPK-PW internal.']);

        $count = DB::transaction(function () use ($all, $data, $request) {
            $ids = $data['employee_ids'] ?? [];
            $employees = $this->eligibleEmployees()
                ->whereKeyNot($data['supervisor_user_id'])
                ->when(!$all, fn ($query) => $query->whereKey($ids))
                ->with('dailyReportAssignment')->orderBy('id')->lockForUpdate()->get();

            if ($employees->isEmpty() || (!$all && $employees->count() !== count($ids))) {
                throw ValidationException::withMessages([
                    'employee_ids' => 'Pilih pegawai PPPK-PW internal. Kasubag/Atasan tidak dapat memantau laporannya sendiri.',
                ]);
            }

            foreach ($employees as $employee) {
                $assignment = $employee->dailyReportAssignment ?? $employee->createDailyReportAssignment($request->user()->id);
                $assignment->update(['supervisor_user_id' => $data['supervisor_user_id']]);
            }

            return $employees->count();
        }, 3);

        return back()->with('success', "Kasubag/Atasan berhasil ditetapkan untuk {$count} pegawai.");
    }

    public function updateSupervisor(Request $request, DailyReportAssignment $assignment)
    {
        abort_unless($request->user()->role === 'superadmin', 403);
        $data = $request->validate([
            'supervisor_user_id' => ['required', Rule::notIn([$assignment->user_id]), \App\Support\UserRoles::existsRule('kasubag_pppk_pw')],
        ]);
        $assignment->update($data);

        return back()->with('success', 'Kasubag pemantau berhasil ditetapkan.');
    }

 public function template(){abort_unless(auth()->user()->role==='superadmin',403);$rows=[['Email Google Pegawai','Email/Username Kasubag','Tanggal Mulai','Tanggal Selesai','Status Aktif'],['pegawai@gmail.com','kasubag@jabarprov.go.id',now()->format('Y-m-d'),now()->addYear()->format('Y-m-d'),'Ya']];return Excel::download(new class($rows)implements \Maatwebsite\Excel\Concerns\FromArray,\Maatwebsite\Excel\Concerns\ShouldAutoSize,\Maatwebsite\Excel\Concerns\WithStyles{public function __construct(private array $rows){}public function array():array{return $this->rows;}public function styles(\PhpOffice\PhpSpreadsheet\Worksheet\Worksheet $sheet):array{$sheet->freezePane('A2');return[1=>['font'=>['bold'=>true,'color'=>['argb'=>'FFFFFFFF']],'fill'=>['fillType'=>'solid','startColor'=>['argb'=>'FF284B9B']]]];}},'template-import-pegawai-pppk-pw.xlsx');}
 public function import(Request $r){abort_unless(auth()->user()->role==='superadmin',403);$r->validate(['file'=>'required|file|mimes:xlsx,xls|max:10240']);$institution=Institution::where('is_internal_bpsdm',true)->firstOrFail();$employmentStatus=EmploymentStatus::where('code','PPPK-PW')->first();$rows=collect(IOFactory::load($r->file('file')->getRealPath())->getActiveSheet()->toArray());$header=$rows->shift();if(!$header)return back()->with('error','File tidak memiliki header. Gunakan template resmi.');$keys=collect($header)->map(fn($v)=>\Illuminate\Support\Str::slug((string)$v,'_'))->all();$created=0;$updated=0;$linked=0;$skipped=[];foreach($rows as $index=>$row){$data=array_combine($keys,array_pad(array_values($row),count($keys),null));$email=strtolower(trim((string)($data['email_google_pegawai']??'')));$supervisorLogin=trim((string)($data['email_username_kasubag']??''));$start=$this->excelDate($data['tanggal_mulai']??null);$end=$this->excelDate($data['tanggal_selesai']??null);if(!filter_var($email,FILTER_VALIDATE_EMAIL)||$supervisorLogin===''||!$start){$skipped[]='baris '.($index+2).' (data wajib tidak valid)';continue;}$supervisor=User::withRoles(['kasubag_pppk_pw'])->where(fn($q)=>$q->whereRaw('LOWER(username)=?',[strtolower($supervisorLogin)])->orWhere('nip_nik',$supervisorLogin))->first();if(!$supervisor){$skipped[]='baris '.($index+2).' (Kasubag tidak ditemukan)';continue;}if($end&&$end<$start){$skipped[]='baris '.($index+2).' (tanggal selesai sebelum mulai)';continue;}$user=User::whereRaw('LOWER(username)=?',[$email])->first();if($user){$user->update(['institution_id'=>$institution->id,'instansi'=>$institution->name,'employment_status_id'=>$employmentStatus?->id,'status_kepegawaian'=>$employmentStatus?->name?:'PPPK-PW']);$linked++;}$existing=DailyReportAssignment::where('employee_email',$email)->first();DailyReportAssignment::updateOrCreate(['employee_email'=>$email],['user_id'=>$user?->id,'supervisor_user_id'=>$supervisor->id,'institution_id'=>$institution->id,'start_date'=>$start,'end_date'=>$end,'is_active'=>$this->truthy($data['status_aktif']??'Ya'),'created_by'=>auth()->id()]);$existing?$updated++:$created++;}return back()->with('success',"Import selesai: {$created} ditambahkan, {$updated} diperbarui, {$linked} akun langsung terhubung".($skipped?'; '.count($skipped).' dilewati: '.implode(', ',$skipped):'').'.');}
 public function reports(Request $r){$this->allowed();$year=(int)$r->input('year',today()->year);$scope=DailyReport::query();if(auth()->user()->role==='kasubag_pppk_pw')$scope->whereHas('assignment',fn($x)=>$x->where('supervisor_user_id',auth()->id()));$availableYears=(clone $scope)->selectRaw('SUBSTR(report_date, 1, 4) as year')->distinct()->orderByDesc('year')->pluck('year')->map(fn($value)=>(int)$value);if(!$availableYears->contains(today()->year))$availableYears->push(today()->year);if(!$availableYears->contains($year))$year=today()->year;$reports=$scope->with(['assignment.user','items'])->whereYear('report_date',$year)->orderByDesc('report_date')->get();$months=$reports->groupBy(fn($report)=>$report->report_date->format('Y-m'))->map(fn($monthReports)=>['label'=>$monthReports->first()->report_date->translatedFormat('F Y'),'reports'=>$monthReports,'employees'=>$monthReports->groupBy('assignment_id')->sortBy(fn($employeeReports)=>strtolower($employeeReports->first()->assignment->user?->name?:$employeeReports->first()->assignment->employee_email))])->sortKeysDesc();return view('daily-report-management.reports-monthly',compact('months','year','availableYears'));}
 public function month(string $month){$this->allowed();abort_unless(preg_match('/^\d{4}-(0[1-9]|1[0-2])$/',$month),404);$period=\Carbon\Carbon::createFromFormat('Y-m',$month)->startOfMonth();$periodEnd=$period->copy()->endOfMonth();$assignments=DailyReportAssignment::with(['user','reports'=>fn($q)=>$q->with('items')->whereBetween('report_date',[$period->toDateString(),$periodEnd->toDateString()])->orderBy('report_date')])->where(fn ($query) => $query
            ->where(fn ($window) => $window->whereDate('start_date', '<=', $periodEnd)
                ->where(fn ($end) => $end->whereNull('end_date')->orWhereDate('end_date', '>=', $period)))
            ->orWhereHas('reports', fn ($reports) => $reports->whereBetween('report_date', [$period->toDateString(), $periodEnd->toDateString()])));if(auth()->user()->role==='kasubag_pppk_pw')$assignments->where('supervisor_user_id',auth()->id());$employees=$assignments->get()->sortBy(fn($assignment)=>strtolower($assignment->user?->name?:$assignment->employee_email))->values();$reports=$employees->flatMap->reports;return view('daily-report-management.report-month',compact('period','reports','employees'));}
 public function monthlyZip(string $month){$this->allowed();abort_unless(preg_match('/^\d{4}-(0[1-9]|1[0-2])$/',$month),404);$period=\Carbon\Carbon::createFromFormat('Y-m',$month)->startOfMonth();$periodEnd=$period->copy()->endOfMonth();$query=DailyReportAssignment::with(['user','supervisor','reports'=>fn($q)=>$q->with('items')->whereBetween('report_date',[$period->toDateString(),$periodEnd->toDateString()])->orderBy('report_date')])->whereHas('reports', fn ($reports) => $reports->whereBetween('report_date', [$period->toDateString(), $periodEnd->toDateString()]));if(auth()->user()->role==='kasubag_pppk_pw')$query->where('supervisor_user_id',auth()->id());$assignments=$query->get()->filter(fn($assignment)=>$assignment->reports->isNotEmpty());if($assignments->isEmpty())return back()->with('error','Belum ada laporan yang dapat diekspor pada '.$period->translatedFormat('F Y').'.');$path=tempnam(sys_get_temp_dir(),'pppk-pw-zip-');$zip=new ZipArchive();abort_unless($path&&$zip->open($path,ZipArchive::CREATE|ZipArchive::OVERWRITE)===true,500,'ZIP laporan tidak dapat dibuat.');foreach($assignments as $a){$reports=$a->reports;$pdf=Pdf::loadView('daily-reports.monthly-pdf',['a'=>$a,'reports'=>$reports,'month'=>$period])->setPaper('a4','portrait')->output();$identity=$a->user?->nip_nik?:$a->employee_email;$name=Str::slug($a->user?->name?:$a->employee_email);$zip->addFromString(($name?:'pegawai').'-'.Str::slug((string)$identity).'-'.$month.'.pdf',$pdf);}$zip->close();return response()->download($path,'laporan-pppk-pw-'.$month.'.zip')->deleteFileAfterSend(true);}
 private function truthy($value):bool{return in_array(strtolower(trim((string)$value)),['ya','y','1','aktif','true'],true);}
 private function excelDate($value):?string{if(blank($value))return null;try{if(is_numeric($value))return \PhpOffice\PhpSpreadsheet\Shared\Date::excelToDateTimeObject($value)->format('Y-m-d');return \Carbon\Carbon::parse($value)->format('Y-m-d');}catch(\Throwable){return null;}}
}
