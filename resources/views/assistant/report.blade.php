<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $report['title'] ?? 'School Report' }} — {{ $report['school_name'] ?? 'Hande High School' }}</title>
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
            max-width: 1120px;
            margin: 0 auto;
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 14px;
            padding: 28px 32px;
            box-shadow: 0 10px 25px rgba(15, 23, 42, 0.06);
        }
        .toolbar {
            display: flex;
            flex-wrap: wrap;
            justify-content: space-between;
            align-items: center;
            gap: 10px;
            margin-bottom: 20px;
            padding-bottom: 14px;
            border-bottom: 1px solid #e2e8f0;
        }
        .badge {
            display: inline-block;
            font-size: 11px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: .06em;
            background: #ecfdf5;
            color: #047857;
            border: 1px solid #a7f3d0;
            padding: 4px 10px;
            border-radius: 999px;
        }
        .btn-group { display: flex; flex-wrap: wrap; gap: 8px; }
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
        .btn:hover { background: #f8fafc; }
        .btn-primary { background: #0f766e; border-color: #0f766e; color: #ffffff; }
        .btn-primary:hover { background: #115e59; }
        .btn-indigo { background: #4f46e5; border-color: #4f46e5; color: #ffffff; }
        .btn-indigo:hover { background: #4338ca; }
        .header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: 16px;
            margin-bottom: 18px;
        }
        .school-name { font-size: 13px; font-weight: 700; text-transform: uppercase; letter-spacing: .08em; color: #0f766e; }
        h1 { margin: 4px 0 4px; font-size: 22px; color: #0f172a; }
        .subtitle { font-size: 13px; color: #475569; }
        .meta { text-align: right; font-size: 11px; color: #64748b; line-height: 1.6; }
        .metrics {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(160px, 1fr));
            gap: 12px;
            margin-bottom: 20px;
        }
        .metric-card {
            border: 1px solid #e2e8f0;
            border-radius: 10px;
            padding: 12px 14px;
            background: #f8fafc;
        }
        .metric-label { font-size: 10px; font-weight: 700; text-transform: uppercase; letter-spacing: .06em; color: #64748b; }
        .metric-value { font-size: 20px; font-weight: 700; color: #0f172a; margin-top: 4px; }
        .table-wrap { overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; font-size: 12px; }
        th {
            background: #f1f5f9;
            color: #334155;
            font-size: 11px;
            text-transform: uppercase;
            letter-spacing: .04em;
            text-align: left;
            padding: 9px 10px;
            border-bottom: 2px solid #cbd5e1;
        }
        td {
            padding: 8px 10px;
            border-bottom: 1px solid #e2e8f0;
            color: #0f172a;
        }
        tr:nth-child(even) td { background: #f8fafc; }
        .empty { text-align: center; padding: 32px; color: #64748b; }
        .footer-note {
            margin-top: 18px;
            font-size: 11px;
            color: #64748b;
            border-top: 1px solid #e2e8f0;
            padding-top: 10px;
            display: flex;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 8px;
        }
        @media print {
            body { background: #ffffff; padding: 0; }
            .sheet { box-shadow: none; border: none; padding: 0; max-width: none; }
            .no-print { display: none !important; }
            th { background: #e2e8f0 !important; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        }
    </style>
</head>
<body>
    <div class="sheet">
        <div class="toolbar no-print">
            <span class="badge">Read-Only Live ERP Report</span>
            <div class="btn-group">
                <button type="button" class="btn btn-primary" onclick="window.print()">🖨 Print / Save PDF</button>
                <a href="{{ $csvUrl }}" class="btn btn-indigo">⬇ Download CSV (Excel)</a>
                <button type="button" class="btn" id="shareReportBtn" onclick="shareSummary()">📤 Share / Copy Summary</button>
                <button type="button" class="btn" onclick="window.close()">✕ Close</button>
            </div>
        </div>

        <div class="header">
            <div>
                <div class="school-name">{{ $report['school_name'] ?? 'Hande High School' }}</div>
                <h1>{{ $report['title'] ?? 'System Report' }}</h1>
                <div class="subtitle">{{ $report['subtitle'] ?? '' }}</div>
            </div>
            <div class="meta">
                <div><strong>Generated:</strong> {{ $report['generated_at'] ?? now()->format('d M Y, H:i') }}</div>
                <div><strong>Prepared for:</strong> {{ $report['generated_by'] ?? 'Authorized User' }}</div>
                <div><strong>Source:</strong> Live Read-Only Database</div>
            </div>
        </div>

        @if(! empty($report['metrics']))
            <div class="metrics">
                @foreach($report['metrics'] as $m)
                    <div class="metric-card">
                        <div class="metric-label">{{ $m['label'] }}</div>
                        <div class="metric-value">{{ $m['value'] }}</div>
                    </div>
                @endforeach
            </div>
        @endif

        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        @foreach((array) ($report['columns'] ?? []) as $col)
                            <th>{{ $col }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @forelse((array) ($report['rows'] ?? []) as $row)
                        <tr>
                            @foreach((array) $row as $cell)
                                <td>{{ $cell }}</td>
                            @endforeach
                        </tr>
                    @empty
                        <tr>
                            <td colspan="{{ max(1, count((array) ($report['columns'] ?? []))) }}" class="empty">
                                No matching live records found for the requested filters.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="footer-note">
            <span>{{ $report['school_name'] ?? 'Hande High School' }} · Official Read-Only Report</span>
            <span>Total Records: {{ number_format(count((array) ($report['rows'] ?? []))) }}</span>
        </div>
    </div>

    <script>
        function shareSummary() {
            var title = @json(($report['school_name'] ?? 'Hande High School') . ' — ' . ($report['title'] ?? 'Report'));
            var subtitle = @json($report['subtitle'] ?? '');
            var metrics = @json($report['metrics'] ?? []);
            var lines = [title, subtitle, ''];
            metrics.forEach(function(m) { lines.push(m.label + ': ' + m.value); });
            lines.push('', 'Generated: ' + @json($report['generated_at'] ?? ''));
            var text = lines.join('\n');

            if (navigator.share) {
                navigator.share({ title: title, text: text }).catch(function() {});
                return;
            }
            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(text).then(function() {
                    var btn = document.getElementById('shareReportBtn');
                    if (btn) {
                        btn.textContent = '✓ Summary Copied!';
                        setTimeout(function() { btn.textContent = '📤 Share / Copy Summary'; }, 2200);
                    }
                });
            }
        }
    </script>
</body>
</html>
