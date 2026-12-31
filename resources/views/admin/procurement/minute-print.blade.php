<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $minute->minute_number }} — {{ $school->name }}</title>
    <style>
        * { box-sizing: border-box; }
        body {
            margin: 0;
            padding: 24px;
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Arial, sans-serif;
            background: #f1f5f9;
            color: #0f172a;
        }
        .sheet {
            max-width: 900px;
            margin: 0 auto;
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 14px;
            padding: 32px 36px;
            box-shadow: 0 10px 25px rgba(15, 23, 42, 0.06);
        }
        .toolbar {
            display: flex;
            flex-wrap: wrap;
            justify-content: space-between;
            align-items: center;
            gap: 10px;
            margin-bottom: 22px;
            padding-bottom: 14px;
            border-bottom: 1px solid #e2e8f0;
        }
        .btn {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 8px 14px;
            border-radius: 8px;
            font-size: 12px;
            font-weight: 600;
            text-decoration: none;
            cursor: pointer;
            border: 1px solid #cbd5e1;
            background: #ffffff;
            color: #1e293b;
        }
        .btn-primary { background: #0f766e; border-color: #0f766e; color: #ffffff; }
        .btn-indigo { background: #4f46e5; border-color: #4f46e5; color: #ffffff; }
        .header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: 16px;
            border-bottom: 2px solid #0f172a;
            padding-bottom: 14px;
            margin-bottom: 20px;
        }
        .school-name { font-size: 13px; font-weight: 800; text-transform: uppercase; letter-spacing: .08em; color: #0f766e; }
        h1 { margin: 4px 0 4px; font-size: 20px; color: #0f172a; }
        .minute-pill {
            display: inline-block;
            font-family: ui-monospace, SFMono-Regular, Menlo, monospace;
            font-size: 13px;
            font-weight: 800;
            background: #ecfdf5;
            color: #047857;
            border: 1px solid #6ee7b7;
            padding: 5px 12px;
            border-radius: 8px;
        }
        .grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 12px; margin-bottom: 20px; font-size: 12px; }
        .box { border: 1px solid #e2e8f0; border-radius: 10px; padding: 12px 14px; background: #f8fafc; }
        .label { font-size: 10px; font-weight: 700; text-transform: uppercase; letter-spacing: .06em; color: #64748b; margin-bottom: 4px; }
        .section { margin-bottom: 18px; }
        .section h2 { font-size: 13px; text-transform: uppercase; letter-spacing: .05em; color: #334155; border-bottom: 1px solid #e2e8f0; padding-bottom: 6px; margin-bottom: 8px; }
        .prose { font-size: 13px; line-height: 1.65; white-space: pre-wrap; color: #1e293b; }
        .resolution-box { border-left: 4px solid #0f766e; background: #f0fdfa; padding: 12px 16px; border-radius: 0 8px 8px 0; font-size: 13px; line-height: 1.6; white-space: pre-wrap; }
        table { width: 100%; border-collapse: collapse; font-size: 12px; margin-top: 6px; }
        th, td { text-align: left; padding: 7px 10px; border-bottom: 1px solid #e2e8f0; }
        th { background: #f1f5f9; font-size: 11px; text-transform: uppercase; color: #475569; }
        .signatures { display: grid; grid-template-columns: repeat(3, 1fr); gap: 28px; margin-top: 44px; font-size: 12px; }
        .sig-line { border-top: 1px solid #334155; padding-top: 6px; }
        @media print {
            body { background: #ffffff; padding: 0; }
            .sheet { box-shadow: none; border: none; padding: 0; max-width: none; }
            .no-print { display: none !important; }
        }
    </style>
</head>
<body>
    <div class="sheet">
        <div class="toolbar no-print">
            <a href="{{ route('admin.procurement.requisitions.show', $minute->requisition) }}" class="btn">&larr; Back to Requisition {{ $minute->requisition->requisition_number }}</a>
            <div style="display:flex; gap:8px; flex-wrap:wrap;">
                @if($minute->attachment_path)
                    <a href="{{ route('admin.procurement.minutes.attachment', $minute) }}" class="btn btn-indigo">📎 Download Signed Attachment</a>
                @endif
                <button type="button" class="btn btn-primary" onclick="window.print()">🖨 Print / Save PDF</button>
            </div>
        </div>

        <div class="header">
            <div>
                <div class="school-name">{{ $school->name }}</div>
                <h1>Procurement Committee Meeting Minutes</h1>
                <div style="font-size: 13px; color: #475569;">{{ $minute->meeting_title }}</div>
            </div>
            <div style="text-align: right;">
                <div class="minute-pill">{{ $minute->minute_number }}</div>
                <div style="font-size: 11px; color: #64748b; margin-top: 6px;">Date: {{ $minute->meeting_date?->format('d M Y') }}</div>
            </div>
        </div>

        <div class="grid">
            <div class="box">
                <div class="label">Linked Requisition</div>
                <div><strong>{{ $minute->requisition->requisition_number }}</strong> ({{ ucfirst(str_replace('_', ' ', $minute->requisition->status)) }})</div>
                <div style="color:#475569; margin-top:2px;">Dept: {{ $minute->requisition->department?->name ?? 'General' }} · By: {{ $minute->requisition->requester?->name ?? 'Staff' }}</div>
            </div>
            <div class="box">
                <div class="label">Chairperson &amp; Action Officer</div>
                <div><strong>Chair:</strong> {{ $minute->chairperson ?: 'Procurement Chair (Deputy Headmaster)' }}</div>
                <div style="color:#475569; margin-top:2px;"><strong>Assigned Officer (RFQ/Quotes):</strong> {{ $minute->assigned_officer ?: 'Procurement Team' }}</div>
            </div>
        </div>

        @if($minute->attendees)
            <div class="section">
                <h2>Committee Members Present</h2>
                <div class="prose">{{ $minute->attendees }}</div>
            </div>
        @endif

        <div class="section">
            <h2>Requisition Items Under Deliberation</h2>
            <table>
                <thead>
                    <tr>
                        <th>Item / Service</th>
                        <th>Code</th>
                        <th>Quantity</th>
                        <th>Notes</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($minute->requisition->items as $li)
                        <tr>
                            <td>{{ $li->item?->name }}</td>
                            <td>{{ $li->item?->code }}</td>
                            <td>{{ rtrim(rtrim(number_format((float) $li->quantity, 4, '.', ''), '0'), '.') }} {{ $li->item?->unit_of_measure }}</td>
                            <td>{{ $li->notes ?: '—' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <div class="section">
            <h2>Deliberations &amp; Discussion</h2>
            <div class="prose">{{ $minute->deliberations }}</div>
        </div>

        <div class="section">
            <h2>Committee Resolution / Decision</h2>
            <div class="resolution-box">{{ $minute->resolution }}</div>
        </div>

        <div style="font-size: 11px; color: #64748b; margin-top: 12px;">
            Minutes recorded by <strong>{{ $minute->recorder?->name ?? 'Committee Secretary' }}</strong> on {{ $minute->created_at?->format('d M Y, H:i') }}.
        </div>

        <div class="signatures">
            <div class="sig-line"><strong>Procurement Chair (Deputy Head)</strong><br>Signature &amp; Date</div>
            <div class="sig-line"><strong>Committee Secretary</strong><br>Signature &amp; Date</div>
            <div class="sig-line"><strong>Headmaster / Bursar</strong><br>Signature &amp; Date</div>
        </div>
    </div>
</body>
</html>
