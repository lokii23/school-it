<?php

namespace App\Http\Controllers;

use App\Models\Section;
use App\Models\StudentEnrollment;
use App\Models\Subject;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class GraduateController extends Controller
{
    public function index(Request $request)
    {
        $graduates = $this->query($request)
            ->orderByDesc('graduated_at')
            ->orderByRaw('COALESCE(last_name, name), name')
            ->paginate(15)
            ->withQueryString();

        $batches = User::where('role', 'graduate')->whereNotNull('graduation_label')
            ->distinct()->orderByDesc('graduation_label')->pluck('graduation_label');

        $inSection = User::where('role', 'student')->where('is_irregular', false)->whereNotNull('section_id')
            ->selectRaw('section_id, count(*) as c')->groupBy('section_id')->pluck('c', 'section_id');

        $sections = Section::orderBy('name')->get()->map(fn ($s) => [
            'id' => $s->id, 'name' => $s->name, 'count' => (int) ($inSection[$s->id] ?? 0),
        ])->values();

        // Active students the admin can pick one by one
        $pool = User::with('section')->where('role', 'student')
            ->orderByRaw('COALESCE(last_name, name), name')->get()
            ->map(fn ($u) => [
                'id'     => (string) $u->id,
                'name'   => $u->list_name,
                'number' => $u->student_number,
                'where'  => $u->is_irregular ? 'Irregular' : ($u->section->name ?? 'No section'),
                'search' => mb_strtolower($u->name . ' ' . $u->email . ' ' . $u->student_number),
            ])->values();

        return view('graduates.index', [
            'graduates' => $graduates,
            'batches'   => $batches,
            'sections'  => $sections,
            'pool'      => $pool,
            'total'     => User::where('role', 'graduate')->count(),
            'thisYear'  => User::where('role', 'graduate')->whereYear('graduated_at', now()->year)->count(),
        ]);
    }

    // Close the accounts of a whole section, or of the students picked
    public function store(Request $request)
    {
        $data = $request->validate([
            'mode'          => ['required', Rule::in(['section', 'students'])],
            'section_id'    => ['required_if:mode,section', 'nullable', 'exists:sections,id'],
            'student_ids'   => ['required_if:mode,students', 'nullable', 'array'],
            'student_ids.*' => ['integer'],
            'label'         => ['required', 'string', 'max:60'],
            'graduated_on'  => ['nullable', 'date', 'before_or_equal:today'],
        ], [
            'section_id.required_if'       => 'Choose a section.',
            'student_ids.required_if'      => 'Tick at least one student.',
            'label.required'               => 'Name this group, for example Class of 2026.',
            'graduated_on.before_or_equal' => 'The graduation date cannot be in the future.',
        ]);

        $students = $data['mode'] === 'section'
            ? User::where('role', 'student')->where('is_irregular', false)->where('section_id', $data['section_id'])->get()
            : User::where('role', 'student')->whereIn('id', $data['student_ids'])->get();

        if ($students->isEmpty()) {
            return back()->withInput()->with('error', 'There are no active students to graduate there.');
        }

        $label = trim($data['label']);
        $on    = ! empty($data['graduated_on']) ? Carbon::parse($data['graduated_on'])->startOfDay() : now();
        $by    = $request->user()->id;

        DB::transaction(function () use ($students, $label, $on, $by) {
            foreach ($students as $s) {
                $this->graduate($s, $label, $on, $by);
            }
        });

        $this->endSessions($students->pluck('id')->all());

        $n = $students->count();

        return redirect()->route('graduates.index')
            ->with('success', "{$n} " . Str::plural('student', $n) . " graduated as “{$label}”. Their accounts are closed. Grades and records are kept.");
    }

    // Open the account again and put the student back where they were
    public function restore(Request $request, User $user)
    {
        abort_unless($user->role === 'graduate', 404);

        $d         = $user->graduation_data ?? [];
        $irregular = ! empty($d['irregular']);
        $sectionId = (! $irregular && ! empty($d['section_id']) && Section::whereKey($d['section_id'])->exists())
            ? (int) $d['section_id']
            : null;

        $restoredSubjects = 0;

        DB::transaction(function () use ($user, $d, $irregular, $sectionId, &$restoredSubjects) {
            $user->forceFill([
                'role'             => 'student',
                'section_id'       => $sectionId,
                'is_irregular'     => $irregular,
                'graduated_at'     => null,
                'graduation_label' => null,
                'graduation_data'  => null,
                'graduated_by'     => null,
            ])->save();

            if ($irregular) {
                foreach ($d['enrollments'] ?? [] as $e) {
                    if (Subject::whereKey($e['subject_id'] ?? 0)->exists() && Section::whereKey($e['section_id'] ?? 0)->exists()) {
                        StudentEnrollment::firstOrCreate(
                            ['student_id' => $user->id, 'subject_id' => $e['subject_id']],
                            ['section_id' => $e['section_id']]
                        );
                        $restoredSubjects++;
                    }
                }
            }
        });

        $where = $irregular
            ? "with {$restoredSubjects} of their subjects"
            : ($sectionId ? 'in ' . Section::find($sectionId)->name : 'without a section (the old one no longer exists), so place them in Section Management');

        return back()->with('success', "{$user->name} is active again and can sign in, {$where}.");
    }

    public function export(Request $request): StreamedResponse
    {
        $rows = $this->query($request)->orderByDesc('graduated_at')->orderByRaw('COALESCE(last_name, name), name')->get();

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");   // UTF-8 BOM so Excel reads names correctly

            fputcsv($out, ['Student ID', 'Name', 'Email', 'Last section', 'Group', 'Graduated on']);

            foreach ($rows as $g) {
                $d = $g->graduation_data ?? [];

                fputcsv($out, array_map([$this, 'safeCell'], [
                    $g->student_number ?? '',
                    $g->list_name,
                    $g->email,
                    ! empty($d['irregular']) ? 'Irregular' : ($d['section'] ?? ''),
                    $g->graduation_label ?? '',
                    $g->graduated_at?->format('Y-m-d') ?? '',
                ]));
            }

            fclose($out);
        }, 'graduates-' . now()->format('Ymd') . '.csv', ['Content-Type' => 'text/csv']);
    }

    // ---------- helpers ----------

    private function query(Request $request)
    {
        return User::where('role', 'graduate')
            ->when($request->q, fn ($q, $s) => $q->where(fn ($w) => $w
                ->where('name', 'like', "%{$s}%")
                ->orWhere('email', 'like', "%{$s}%")
                ->orWhere('student_number', 'like', "%{$s}%")))
            ->when($request->batch, fn ($q, $b) => $q->where('graduation_label', $b));
    }

    // Saves what is needed to undo it, then takes the student out of every live list
    private function graduate(User $s, string $label, Carbon $on, int $by): void
    {
        $section = $s->section_id ? Section::find($s->section_id) : null;

        $snapshot = [
            'section_id'  => $s->section_id,
            'section'     => $section?->name,
            'year_level'  => $section?->year_level,
            'irregular'   => (bool) $s->is_irregular,
            'enrollments' => StudentEnrollment::where('student_id', $s->id)->get(['subject_id', 'section_id'])
                ->map(fn ($e) => ['subject_id' => $e->subject_id, 'section_id' => $e->section_id])->all(),
        ];

        StudentEnrollment::where('student_id', $s->id)->delete();

        $s->forceFill([
            'role'             => 'graduate',
            'section_id'       => null,
            'is_irregular'     => false,
            'graduated_at'     => $on,
            'graduation_label' => $label,
            'graduation_data'  => $snapshot,
            'graduated_by'     => $by,
            'remember_token'   => null,   // "remember me" cookies stop working
        ])->save();
    }

    // Signs the accounts out on every device straight away (database sessions only)
    private function endSessions(array $ids): void
    {
        $table = config('session.table', 'sessions');

        if (config('session.driver') === 'database' && Schema::hasTable($table)) {
            DB::table($table)->whereIn('user_id', $ids)->delete();
        }
    }

    // Stops spreadsheet formula injection in exported files
    private function safeCell($value)
    {
        return is_string($value) && preg_match('/^[=+\-@]/', $value) ? "'" . $value : $value;
    }
}