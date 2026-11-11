@extends('layouts.app')

@section('content')
<div class="mx-auto max-w-5xl space-y-5">
    <div><a href="{{ route('admin.admissions.index') }}" class="text-xs text-indigo-300">← Admissions</a><h1 class="mt-2 text-xl font-semibold text-slate-50">Record a 2027 application</h1><p class="mt-1 text-sm text-slate-400">This records an application only. It does not create a student, enrollment, invoice or payment.</p></div>
    @if($errors->any())<div class="rounded-lg border border-red-500/40 bg-red-500/10 p-3 text-sm text-red-200"><ul class="list-inside list-disc">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
    <form method="POST" enctype="multipart/form-data" action="{{ route('admin.admissions.store') }}" class="space-y-5">@csrf
        <section class="rounded-xl border border-slate-800 bg-slate-900/80 p-5"><h2 class="mb-4 font-semibold text-slate-100">Intake and student</h2><div class="grid gap-4 md:grid-cols-2">
            <label class="text-xs text-slate-300">Entry form<select name="entry_form" required class="mt-1 w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-white"><option value="">Select intake</option>@foreach(['Form 1','Form 5'] as $form)<option @selected(old('entry_form')===$form)>{{ $form }}</option>@endforeach</select></label>
            <label class="text-xs text-slate-300">Requested class / stream (optional)<select name="requested_class_id" class="mt-1 w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-white"><option value="">Assign during review</option>@foreach($classes as $class)<option value="{{ $class->id }}" @selected(old('requested_class_id')==$class->id)>{{ $class->grade }} · {{ $class->name }}</option>@endforeach</select></label>
            @foreach(['student_first_name'=>'First name','student_other_names'=>'Other names','student_last_name'=>'Last name','birth_certificate_number'=>'Birth certificate / ID number'] as $field=>$label)
                <label class="text-xs text-slate-300">{{ $label }}<input name="{{ $field }}" type="text" value="{{ old($field) }}" @required(in_array($field, ['student_first_name','student_last_name'])) class="mt-1 w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-white"></label>
            @endforeach
            <label class="text-xs text-slate-300">Date of birth<input name="student_date_of_birth" type="date" required max="{{ now()->subDay()->toDateString() }}" value="{{ old('student_date_of_birth') }}" class="mt-1 w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-white"></label>
            <label class="text-xs text-slate-300">Gender<select name="student_gender" required class="mt-1 w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-white"><option value="">Select gender</option><option value="female" @selected(old('student_gender')==='female')>Female</option><option value="male" @selected(old('student_gender')==='male')>Male</option></select></label>
            <label class="text-xs text-slate-300">Previous school<input name="previous_school" required value="{{ old('previous_school') }}" class="mt-1 w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-white"></label>
            <label class="text-xs text-slate-300">Residency preference<select name="residency" required class="mt-1 w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-white"><option value="day" @selected(old('residency','day')==='day')>Day</option><option value="boarding" @selected(old('residency')==='boarding')>Boarding</option></select></label>
            <label class="text-xs text-slate-300 md:col-span-2">Form 5 subject combination or note<textarea name="subject_combination" rows="2" class="mt-1 w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-white">{{ old('subject_combination') }}</textarea></label>
        </div></section>

        <section class="rounded-xl border border-slate-800 bg-slate-900/80 p-5"><h2 class="mb-4 font-semibold text-slate-100">Parent / guardian</h2><div class="grid gap-4 md:grid-cols-2">
            @foreach(['guardian_first_name'=>'First name','guardian_last_name'=>'Last name','guardian_relationship'=>'Relationship','guardian_email'=>'Email','guardian_phone'=>'Primary phone','guardian_alternate_phone'=>'Alternative phone','guardian_address'=>'Address'] as $field=>$label)
                <label class="text-xs text-slate-300">{{ $label }}<input name="{{ $field }}" type="{{ $field==='guardian_email'?'email':'text' }}" value="{{ old($field) }}" @required(in_array($field, ['guardian_first_name','guardian_last_name','guardian_relationship','guardian_phone','guardian_address'])) class="mt-1 w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-white"></label>
            @endforeach
        </div></section>

        <section class="rounded-xl border border-slate-800 bg-slate-900/80 p-5"><h2 class="font-semibold text-slate-100">Required documents and private attachments</h2><p class="mt-1 text-xs text-slate-400">The reviewer sets which documents are required for this individual application. Files are stored privately in the ERP.</p>
            <div class="my-4 grid gap-2 sm:grid-cols-2 lg:grid-cols-3">@foreach($documentCategories as $category)<label class="flex items-center gap-2 text-xs text-slate-300"><input type="checkbox" name="required_document_types[]" value="{{ $category }}" @checked(in_array($category, old('required_document_types', [])))>{{ str($category)->replace('_',' ')->title() }} required</label>@endforeach</div>
            <div class="grid gap-3 sm:grid-cols-2">@foreach($documentCategories as $category)<label class="text-xs text-slate-300">{{ str($category)->replace('_',' ')->title() }}<input type="file" name="documents[{{ $category }}]" accept=".pdf,.jpg,.jpeg,.png,.doc,.docx" class="mt-1 block w-full text-xs text-slate-400"></label>@endforeach</div>
            <p class="mt-3 text-[11px] text-slate-500">PDF, DOC, DOCX, JPG or PNG; up to 10 MB each.</p>
        </section>
        <div class="flex justify-end gap-2"><a href="{{ route('admin.admissions.index') }}" class="rounded-lg border border-slate-700 px-4 py-2 text-sm text-slate-300">Cancel</a><button class="rounded-lg bg-indigo-500 px-5 py-2 text-sm font-semibold text-white">Save application</button></div>
    </form>
</div>
@endsection
