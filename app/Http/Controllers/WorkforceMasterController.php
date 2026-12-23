<?php
namespace App\Http\Controllers;
use App\Models\EmploymentStatus;
use App\Models\Institution;
use App\Models\InstitutionMunicipality;
use App\Models\InstitutionUnit;
use App\Models\InstitutionExternalOption;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Maatwebsite\Excel\Facades\Excel;
class WorkforceMasterController extends Controller {
 private function authorizeAdmin(){abort_unless(auth()->user()->role==='superadmin',403);}
 public function index(Request $request)
 {
  $this->authorizeAdmin();
  $tab = $request->query('tab');
  if (! in_array($tab, ['kabupaten-kota', 'instansi', 'status-kepegawaian'], true)) {
   $tab = 'kabupaten-kota';
  }

  if ($tab === 'instansi' && $request->filled('institution')) {
   return to_route('workforce-masters.units.index', $request->integer('institution'));
  }

  $institutionTab = $request->query('scope');
  if (!in_array($institutionTab, ['kementerian', 'luar-jabar'], true)) $institutionTab = 'perangkat-daerah';
  $externalKind = match ($institutionTab) {
      'kementerian' => 'ministry',
      'luar-jabar' => 'outside_province',
      default => null,
  };

  $data = match ($tab) {
   'instansi' => ['institutions' => Institution::orderBy('sort_order')->orderBy('name')->get(),
       'institutionTab' => $institutionTab, 'externalKind' => $externalKind,
       'externalOptions' => $externalKind ? InstitutionExternalOption::where('kind', $externalKind)->orderBy('name')->get() : collect()],
   'status-kepegawaian' => ['statuses' => EmploymentStatus::orderBy('sort_order')->orderBy('name')->get()],
   'kabupaten-kota' => ['municipalities' => InstitutionMunicipality::orderBy('name')->get()],
  };

  return view('workforce-masters.index', ['tab' => $tab] + $data);
 }

 public function storeExternalOption(Request $request, string $kind)
 {
     $this->authorizeAdmin();
     abort_unless(isset(InstitutionExternalOption::KINDS[$kind]), 404);
     $data = $this->externalOptionData($request, $kind);
     InstitutionExternalOption::create($data + ['kind' => $kind, 'is_active' => true]);

     return $this->externalOptionRedirect($kind)->with('success', 'Data berhasil ditambahkan.');
 }

 public function updateExternalOption(Request $request, InstitutionExternalOption $option)
 {
     $this->authorizeAdmin();
     $option->update($this->externalOptionData($request, $option->kind, $option));
     if ($option->kind === 'ministry') {
         $option->users()->where('institution_scope', 'ministry')->update(['instansi' => $option->name]);
     }

     return $this->externalOptionRedirect($option->kind)->with('success', 'Data berhasil diperbarui.');
 }

 public function destroyExternalOption(InstitutionExternalOption $option)
 {
     $this->authorizeAdmin();
     if ($option->users()->exists()) {
         return $this->externalOptionRedirect($option->kind)->with('error', 'Data sudah digunakan pengguna. Nonaktifkan agar riwayat tetap tersimpan.');
     }
     $option->delete();

     return $this->externalOptionRedirect($option->kind)->with('success', 'Data berhasil dihapus.');
 }

 private function externalOptionData(Request $request, string $kind, ?InstitutionExternalOption $option = null): array
 {
     $data = $request->validate([
         'name' => ['required', 'string', 'max:255', Rule::unique('institution_external_options', 'name')
             ->where('kind', $kind)->ignore($option?->id)],
         'is_active' => [$option ? 'required' : 'nullable', 'boolean'],
     ]);
     if ($kind === 'outside_province' && in_array(Str::lower(trim($data['name'])), ['jawa barat', 'provinsi jawa barat'], true)) {
         throw ValidationException::withMessages(['name' => 'Jawa Barat sudah tersedia sebagai lingkup Pemerintah Provinsi Jawa Barat.']);
     }

     return $data;
 }

 private function externalOptionRedirect(string $kind)
 {
     return to_route('workforce-masters.index', ['tab' => 'instansi', 'scope' => $kind === 'ministry' ? 'kementerian' : 'luar-jabar']);
 }

 public function storeMunicipality(Request $request)
 {
  $this->authorizeAdmin();
  InstitutionMunicipality::create($request->validate([
   'name' => ['required', 'string', 'max:255', Rule::unique('institution_municipalities')],
  ]));

  return to_route('workforce-masters.index', ['tab' => 'kabupaten-kota'])->with('success', 'Kabupaten/kota berhasil ditambahkan.');
 }

 public function updateMunicipality(Request $request, InstitutionMunicipality $municipality)
 {
  $this->authorizeAdmin();
  $municipality->update($request->validate([
   'name' => ['required', 'string', 'max:255', Rule::unique('institution_municipalities')->ignore($municipality)],
   'is_active' => ['required', 'boolean'],
  ]));

  return to_route('workforce-masters.index', ['tab' => 'kabupaten-kota'])->with('success', 'Kabupaten/kota berhasil diperbarui.');
 }
 public function storeInstitution(Request $request)
 {
     $this->authorizeAdmin();
     $data = $request->validate(['name' => 'required|max:255|unique:institutions,name', 'is_internal_bpsdm' => 'nullable|boolean']);
     if ($request->boolean('is_internal_bpsdm')) Institution::query()->update(['is_internal_bpsdm' => false]);
     Institution::create($data + ['code' => $this->institutionCode($data['name']), 'is_active' => true,
         'is_internal_bpsdm' => $request->boolean('is_internal_bpsdm'), 'sort_order' => (int) Institution::max('sort_order') + 1]);
     return to_route('workforce-masters.index', ['tab' => 'instansi'])->with('success', 'Instansi berhasil ditambahkan dengan kode otomatis.');
 }

 public function updateInstitution(Request $request, Institution $institution)
 {
     $this->authorizeAdmin();
     $data = $request->validate(['name' => ['required', 'max:255', Rule::unique('institutions')->ignore($institution)],
         'is_active' => 'required|boolean', 'is_internal_bpsdm' => 'required|boolean']);
     if ($request->boolean('is_internal_bpsdm')) Institution::whereKeyNot($institution->id)->update(['is_internal_bpsdm' => false]);
     $data['code'] = $this->institutionCode($data['name'], $institution->id);
     $institution->update($data);
     return to_route('workforce-masters.index', ['tab' => 'instansi'])->with('success', 'Instansi dan kode otomatis berhasil diperbarui.');
 }

 public function storeStatus(Request $r){$this->authorizeAdmin();$d=$r->validate(['name'=>'required|max:100|unique:employment_statuses,name','code'=>'required|max:50|unique:employment_statuses,code','description'=>'nullable|max:500','sort_order'=>'nullable|integer|min:0']);EmploymentStatus::create($d+['is_active'=>true,'sort_order'=>$d['sort_order']??0]);return to_route('workforce-masters.index', ['tab' => 'status-kepegawaian'])->with('success','Status kepegawaian ditambahkan.');}
 public function updateStatus(Request $r,EmploymentStatus $status){$this->authorizeAdmin();$d=$r->validate(['name'=>['required','max:100',Rule::unique('employment_statuses')->ignore($status)],'code'=>['required','max:50',Rule::unique('employment_statuses')->ignore($status)],'description'=>'nullable|max:500','is_active'=>'required|boolean','sort_order'=>'nullable|integer|min:0']);$status->update($d);return to_route('workforce-masters.index', ['tab' => 'status-kepegawaian'])->with('success','Status kepegawaian diperbarui.');}

 public function destroyInstitution(Institution $institution){$this->authorizeAdmin();if($institution->users()->exists()||$institution->is_internal_bpsdm||InstitutionUnit::where('institution_id',$institution->id)->exists())return to_route('workforce-masters.index', ['tab' => 'instansi'])->with('error','Instansi sudah digunakan atau merupakan instansi internal. Nonaktifkan instansi agar riwayat tetap aman.');$institution->delete();return to_route('workforce-masters.index', ['tab' => 'instansi'])->with('success','Instansi berhasil dihapus.');}
 public function destroyStatus(EmploymentStatus $status){$this->authorizeAdmin();if($status->users()->exists())return to_route('workforce-masters.index', ['tab' => 'status-kepegawaian'])->with('error','Status sudah digunakan oleh akun. Nonaktifkan status agar riwayat tetap aman.');$status->delete();return to_route('workforce-masters.index', ['tab' => 'status-kepegawaian'])->with('success','Status kepegawaian berhasil dihapus.');}

 public function indexUnits(Request $request, Institution $institution)
 {
     $this->authorizeAdmin();
     $units = InstitutionUnit::where('institution_id', $institution->id)->orderBy('sort_order')->orderBy('name')->get()->keyBy('id');
     $children = $units->groupBy('parent_id');
     $openIds = [];
     $unit = $units->get($request->integer('open'));
     while ($unit) {
         $openIds[] = $unit->id;
         $unit = $units->get($unit->parent_id);
     }

     return view('workforce-masters.units', compact('institution', 'units', 'children', 'openIds'));
 }

 public function storeUnit(Request $request, Institution $institution)
 {
     return $this->createUnit($request, $institution);
 }

 public function storeSubunit(Request $request, InstitutionUnit $parent)
 {
     return $this->createUnit($request, $parent->institution, $parent);
 }

 private function createUnit(Request $request, Institution $institution, ?InstitutionUnit $parent = null)
 {
     $this->authorizeAdmin();
     DB::transaction(function () use ($request, $institution, $parent) {
         Institution::whereKey($institution)->lockForUpdate()->firstOrFail();
         if ($parent) $parent->refresh();
         $parentId = $parent?->id;
         $data = $this->unitData($request, $institution, $parentId);
         InstitutionUnit::create($data + [
             'institution_id' => $institution->id, 'parent_id' => $parentId, 'is_active' => true,
             'sort_order' => $this->nextUnitOrder($institution->id, $parentId),
         ]);
     });

     return to_route('workforce-masters.units.index', ['institution' => $institution, 'open' => $parent?->id])
         ->with('success', $parent ? 'Subunit kerja berhasil ditambahkan.' : 'Unit kerja berhasil ditambahkan.');
 }

 public function updateUnit(Request $request, InstitutionUnit $unit)
 {
     $this->authorizeAdmin();
     DB::transaction(function () use ($request, $unit) {
         $institution = Institution::whereKey($unit->institution_id)->lockForUpdate()->firstOrFail();
         $unit->refresh();
         $unit->update($this->unitData($request, $institution, $unit->parent_id, $unit));
     });

     return to_route('workforce-masters.units.index', ['institution' => $unit->institution_id, 'open' => $unit->parent_id])
         ->with('success', 'Unit kerja berhasil diperbarui.');
 }

 public function destroyUnit(InstitutionUnit $unit)
 {
     $this->authorizeAdmin();
     $removed = DB::transaction(function () use ($unit) {
         Institution::whereKey($unit->institution_id)->lockForUpdate()->firstOrFail();
         if ($unit->children()->exists() || $unit->users()->exists()) return false;
         return $unit->delete();
     });
     return to_route('workforce-masters.units.index', ['institution' => $unit->institution_id, 'open' => $unit->parent_id])
         ->with($removed ? 'success' : 'error', $removed ? 'Unit kerja berhasil dihapus.' : 'Unit masih memiliki pengguna atau subunit. Nonaktifkan untuk mempertahankan riwayat.');
 }

 private function unitData(Request $request, Institution $institution, ?int $parentId, ?InstitutionUnit $unit = null): array
 {
     $data = $request->validate([
         'name' => ['required', 'string', 'max:255'],
         'is_active' => [$unit ? 'required' : 'nullable', 'boolean'],
     ]);
     if ($request->has('parent_id') && (int) $request->input('parent_id') !== (int) $parentId) {
         throw ValidationException::withMessages(['parent_id' => 'Induk unit sudah ditetapkan dan tidak dapat diubah.']);
     }
     $data['name'] = trim($data['name']);
     $duplicate = InstitutionUnit::where('institution_id', $institution->id)->where('parent_id', $parentId)
         ->whereRaw('LOWER(name) = ?', [Str::lower($data['name'])])
         ->when($unit, fn ($query) => $query->whereKeyNot($unit->id))->exists();
     if ($duplicate) throw ValidationException::withMessages(['name' => 'Nama unit sudah tersedia pada induk ini.']);
     return $data;
 }

 private function nextUnitOrder(int $institutionId, ?int $parentId): int
 {
     return (int) InstitutionUnit::where('institution_id', $institutionId)->where('parent_id', $parentId)->max('sort_order') + 1;
 }

 public function institutionTemplate(){
  $this->authorizeAdmin();
  $rows = [
      ['Nama Perangkat Daerah', 'Unit Kerja', 'Subunit Kerja', 'Status Aktif'],
      ['Sekretariat Daerah Provinsi Jawa Barat', 'Biro Organisasi', '', 'Ya'],
      ['Dinas Pendidikan Provinsi Jawa Barat', 'KCD I', 'SMAN 1 Surade', 'Ya'],
      ['Dinas Pendidikan Provinsi Jawa Barat', 'KCD I', 'MAN Surade', 'Ya'],
      ['Dinas Pendidikan Provinsi Jawa Barat', 'KCD I', 'SMAN 1 Jampang Kulon', 'Ya'],
      ['Dinas Kesehatan Provinsi Jawa Barat', '', '', 'Ya'],
  ];
  return Excel::download(new class($rows) implements \Maatwebsite\Excel\Concerns\FromArray, \Maatwebsite\Excel\Concerns\ShouldAutoSize, \Maatwebsite\Excel\Concerns\WithStyles {
   public function __construct(private array $rows){}
   public function array():array{return $this->rows;}
   public function styles(\PhpOffice\PhpSpreadsheet\Worksheet\Worksheet $sheet):array{$sheet->freezePane('A2');return[1=>['font'=>['bold'=>true,'color'=>['argb'=>'FFFFFFFF']],'fill'=>['fillType'=>'solid','startColor'=>['argb'=>'FF284B9B']]]];}
  },'template-import-perangkat-daerah.xlsx');
 }

 public function importInstitutions(Request $r){
  $this->authorizeAdmin();$r->validate(['file'=>'required|file|mimes:xlsx,xls|max:10240']);
  $rows=collect(\PhpOffice\PhpSpreadsheet\IOFactory::load($r->file('file')->getRealPath())->getActiveSheet()->toArray());$header=$rows->shift();
  if(!$header)return to_route('workforce-masters.index', ['tab' => 'instansi'])->with('error','File Excel tidak memiliki header. Gunakan template resmi.');
  $keys = collect($header)->map(fn ($value) => Str::slug((string) $value, '_'))->all();
  if (!in_array('nama_perangkat_daerah', $keys, true)) {
      return to_route('workforce-masters.index', ['tab' => 'instansi'])->with('error', 'Kolom Nama Perangkat Daerah wajib tersedia.');
  }
  $created = 0;
  $updated = 0;
  $skipped = [];
  foreach ($rows as $index => $row) {
      $data = array_combine($keys, array_pad(array_values($row), count($keys), null));
      $name = trim((string) ($data['nama_perangkat_daerah'] ?? ''));
      $unitName = trim((string) ($data['unit_kerja'] ?? ''));
      $subunitName = trim((string) ($data['subunit_kerja'] ?? ''));
      if ($name === '' || ($subunitName !== '' && $unitName === '') || max(mb_strlen($name), mb_strlen($unitName), mb_strlen($subunitName)) > 255) {
          if (collect($row)->filter(fn ($value) => filled($value))->isNotEmpty()) $skipped[] = $index + 2;
          continue;
      }
      $active = in_array(Str::lower(trim((string) ($data['status_aktif'] ?? 'ya'))), ['ya', 'y', '1', 'aktif', 'true'], true);
      DB::transaction(function () use ($name, $unitName, $subunitName, $active, &$created, &$updated) {
          $institution = Institution::whereRaw('LOWER(name)=?', [Str::lower($name)])->lockForUpdate()->first();
          if (!$institution) {
              $institution = Institution::create(['name' => $name, 'code' => $this->institutionCode($name),
                  'sort_order' => (int) Institution::max('sort_order') + 1, 'is_active' => $unitName === '' ? $active : true, 'is_internal_bpsdm' => false]);
              $created++;
          } elseif ($unitName === '') {
              $institution->update(['name' => $name, 'code' => $this->institutionCode($name, $institution->id), 'is_active' => $active]);
              $updated++;
          }
          $parentId = null;
          $names = array_values(array_filter([$unitName, $subunitName], fn ($value) => $value !== ''));
          foreach ($names as $depth => $childName) {
              $leaf = $depth === count($names) - 1;
              $unit = InstitutionUnit::where('institution_id', $institution->id)->where('parent_id', $parentId)
                  ->whereRaw('LOWER(name)=?', [Str::lower($childName)])->first();
              if (!$unit) {
                  $unit = InstitutionUnit::create(['institution_id' => $institution->id, 'parent_id' => $parentId,
                      'name' => $childName, 'sort_order' => $this->nextUnitOrder($institution->id, $parentId), 'is_active' => $leaf ? $active : true]);
                  $created++;
              } elseif ($leaf) {
                  $unit->update(['name' => $childName, 'is_active' => $active]);
                  $updated++;
              }
              $parentId = $unit->id;
          }
      });
  }
  $message="Import selesai: {$created} ditambahkan, {$updated} diperbarui".($skipped?', '.count($skipped).' baris dilewati (baris '.implode(', ',$skipped).')':'').'.';return to_route('workforce-masters.index', ['tab' => 'instansi'])->with('success',$message);
 }

 private function institutionCode(string $name, ?int $ignoreId=null):string {
  $base=Str::upper(Str::slug($name,'-'));$base=substr($base?:'INSTANSI',0,40);$code=$base;$number=2;
  while(Institution::where('code',$code)->when($ignoreId,fn($q)=>$q->where('id','!=',$ignoreId))->exists()){$suffix='-'.$number++;$code=substr($base,0,50-strlen($suffix)).$suffix;}
  return $code;
 }
}
