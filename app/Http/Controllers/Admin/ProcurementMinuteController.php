<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\ProcurementMeetingMinute;
use App\Models\ProcurementRequisition;
use App\Models\School;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;

class ProcurementMinuteController extends Controller
{
    private function resolveSchool(): School
    {
        $user = Auth::user();
        $school = $user?->school ?? ($user?->hasRole('super-admin') ? School::first() : null);
        abort_unless($school, 403);

        return $school;
    }

    public function store(Request $request, ProcurementRequisition $requisition)
    {
        $school = $this->resolveSchool();
        abort_unless((int) $requisition->school_id === (int) $school->id, 404);

        $validated = $request->validate([
            'meeting_date' => ['required', 'date'],
            'meeting_title' => ['required', 'string', 'max:255'],
            'chairperson' => ['nullable', 'string', 'max:150'],
            'attendees' => ['nullable', 'string', 'max:2000'],
            'deliberations' => ['required', 'string', 'max:15000'],
            'resolution' => ['required', 'string', 'max:5000'],
            'assigned_officer' => ['nullable', 'string', 'max:150'],
            'attachment' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png,webp,doc,docx', 'max:10240'],
        ]);

        $attachmentPath = null;
        $attachmentName = null;
        if ($request->hasFile('attachment')) {
            $file = $request->file('attachment');
            $attachmentName = $file->getClientOriginalName();
            $attachmentPath = $file->store("procurement/minutes/{$school->id}", 'local');
        }

        $year = \Carbon\Carbon::parse($validated['meeting_date'])->format('Y');
        $minuteNumber = ProcurementMeetingMinute::nextMinuteNumber($school->id, $year);

        $minute = ProcurementMeetingMinute::create([
            'school_id' => $school->id,
            'procurement_requisition_id' => $requisition->id,
            'minute_number' => $minuteNumber,
            'meeting_date' => $validated['meeting_date'],
            'meeting_title' => trim($validated['meeting_title']),
            'chairperson' => trim((string) ($validated['chairperson'] ?? '')) ?: null,
            'attendees' => trim((string) ($validated['attendees'] ?? '')) ?: null,
            'deliberations' => trim($validated['deliberations']),
            'resolution' => trim($validated['resolution']),
            'assigned_officer' => trim((string) ($validated['assigned_officer'] ?? '')) ?: null,
            'attachment_path' => $attachmentPath,
            'attachment_name' => $attachmentName,
            'recorded_by' => Auth::id(),
        ]);

        AuditLog::create([
            'school_id' => $school->id,
            'user_id' => Auth::id(),
            'action' => 'procurement_minutes_recorded',
            'module' => 'procurement',
            'model_type' => ProcurementMeetingMinute::class,
            'model_id' => $minute->id,
            'description' => "Recorded procurement committee minutes {$minute->minute_number} for requisition {$requisition->requisition_number}.",
            'ip_address' => request()->ip(),
            'user_agent' => request()->userAgent(),
        ]);

        return redirect()->route('admin.procurement.requisitions.show', $requisition)
            ->with('success', "Meeting minutes {$minute->minute_number} recorded and attached to {$requisition->requisition_number}.");
    }

    public function show(ProcurementMeetingMinute $minute)
    {
        $school = $this->resolveSchool();
        abort_unless((int) $minute->school_id === (int) $school->id, 404);

        $minute->load(['requisition.requester', 'requisition.department', 'requisition.items.item', 'recorder']);

        return view('admin.procurement.minute-print', [
            'school' => $school,
            'minute' => $minute,
        ]);
    }

    public function downloadAttachment(ProcurementMeetingMinute $minute)
    {
        $school = $this->resolveSchool();
        abort_unless((int) $minute->school_id === (int) $school->id, 404);
        abort_unless($minute->attachment_path && Storage::disk('local')->exists($minute->attachment_path), 404, 'Attached minutes file not found.');

        return Storage::disk('local')->download(
            $minute->attachment_path,
            $minute->attachment_name ?: ($minute->minute_number . '.pdf')
        );
    }

    public function destroy(ProcurementMeetingMinute $minute)
    {
        $school = $this->resolveSchool();
        abort_unless((int) $minute->school_id === (int) $school->id, 404);

        $user = Auth::user();
        abort_unless(
            (int) $minute->recorded_by === (int) $user->id || $user->can('procurement.approve'),
            403
        );

        $num = $minute->minute_number;
        $reqId = $minute->procurement_requisition_id;

        if ($minute->attachment_path && Storage::disk('local')->exists($minute->attachment_path)) {
            Storage::disk('local')->delete($minute->attachment_path);
        }

        $minute->delete();

        AuditLog::create([
            'school_id' => $school->id,
            'user_id' => $user->id,
            'action' => 'procurement_minutes_deleted',
            'module' => 'procurement',
            'model_type' => ProcurementMeetingMinute::class,
            'model_id' => $minute->id,
            'description' => "Deleted procurement committee minutes {$num}.",
            'ip_address' => request()->ip(),
            'user_agent' => request()->userAgent(),
        ]);

        return redirect()->route('admin.procurement.requisitions.show', $reqId)
            ->with('success', "Minutes {$num} removed.");
    }
}
