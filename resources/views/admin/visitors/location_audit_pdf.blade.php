<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Visitor GPS Location Audit Report</title>
    <style>
        @page {
            size: a4 portrait;
            margin: 12mm 14mm 14mm 14mm;
        }
        body {
            font-family: 'DejaVu Sans', sans-serif;
            color: #000000;
            background: #ffffff;
            font-size: 9.5px;
            line-height: 1.35;
            margin: 0;
            padding: 0;
        }
        .header {
            text-align: center;
            border-bottom: 2px solid #000000;
            padding-bottom: 6px;
            margin-bottom: 8px;
        }
        .header h1 {
            margin: 0;
            font-size: 15px;
            font-weight: bold;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            color: #000000;
        }
        .header p {
            margin: 2px 0 0 0;
            font-size: 9px;
            color: #000000;
        }
        .sub-header {
            margin: 1px 0 0 0;
            font-size: 8.5px;
            color: #333333;
        }
        .meta-bar {
            width: 100%;
            margin-bottom: 10px;
            padding-bottom: 6px;
            border-bottom: 1px solid #000000;
        }
        .meta-bar td {
            vertical-align: top;
            font-size: 8.8px;
            color: #000000;
        }
        .report-title {
            font-size: 12.5px;
            font-weight: bold;
            color: #000000;
            text-transform: uppercase;
            letter-spacing: 0.3px;
        }
        .scope-badge {
            color: #222222;
            font-weight: bold;
            font-size: 8.5px;
            margin-top: 2px;
        }
        .info-grid {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 10px;
            border: 1px solid #000000;
        }
        .info-grid td {
            padding: 5px 8px;
            border: 1px solid #cccccc;
            font-size: 8.5px;
            vertical-align: top;
        }
        .info-label {
            font-size: 7.2px;
            font-weight: bold;
            text-transform: uppercase;
            color: #444444;
            margin-bottom: 2px;
        }
        .info-value {
            font-size: 9px;
            font-weight: bold;
            color: #000000;
        }
        .summary-box {
            width: 100%;
            margin-bottom: 10px;
            border-collapse: collapse;
            background: #ffffff;
            border: 1px solid #000000;
        }
        .summary-box td {
            padding: 6px 8px;
            text-align: center;
            border-right: 1px solid #cccccc;
        }
        .summary-box td:last-child {
            border-right: none;
        }
        .summary-label {
            font-size: 7.3px;
            font-weight: bold;
            color: #333333;
            text-transform: uppercase;
        }
        .summary-value {
            font-size: 12.5px;
            font-weight: bold;
            color: #000000;
            margin-top: 1px;
        }
        .report-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 4px;
        }
        .report-table th {
            background: #ffffff;
            color: #000000;
            font-size: 8px;
            font-weight: bold;
            text-transform: uppercase;
            letter-spacing: 0.3px;
            padding: 6px 6px;
            text-align: left;
            border: 1px solid #000000;
        }
        .report-table td {
            padding: 5px 6px;
            font-size: 8.3px;
            color: #000000;
            border: 1px solid #cccccc;
            vertical-align: middle;
        }
        .report-table tr:nth-child(even) td {
            background: #f7f7f7;
        }
        .badge {
            display: inline-block;
            padding: 2px 5px;
            font-size: 7.3px;
            font-weight: bold;
            text-transform: uppercase;
            border: 1px solid #000000;
            background: #ffffff;
            color: #000000;
        }
        .badge-alert {
            background: #e5e5e5;
            border: 1px solid #000000;
            font-weight: bold;
        }
        .mono {
            font-family: 'DejaVu Sans Mono', monospace;
            font-size: 8px;
        }
        .footer {
            position: fixed;
            bottom: 0;
            left: 0;
            right: 0;
            font-size: 7.5px;
            color: #333333;
            border-top: 1px solid #000000;
            padding-top: 4px;
            display: table;
            width: 100%;
        }
        .footer-left {
            display: table-cell;
            text-align: left;
        }
        .footer-right {
            display: table-cell;
            text-align: right;
        }
    </style>
</head>
<body>
    <div class="header">
        <h1>Althesa Village Subdivision</h1>
        <p>Zone 1, Tagbong, Pili, Camarines Sur, 4418 &bull; Management &amp; Administrative Office</p>
        <p class="sub-header">Gate Security &amp; Visitor GPS Monitoring Division &bull; Official Audit Trail Report</p>
    </div>

    <table class="meta-bar">
        <tr>
            <td style="width: 58%;">
                <div class="report-title">Visitor GPS Location Audit Report</div>
                <div class="scope-badge">
                    Visitor ID #{{ $visitor['id'] }} &bull; {{ $visitor['visitor_name'] }} &bull; Status: {{ strtoupper($visitor['status']) }}
                </div>
            </td>
            <td style="width: 42%; text-align: right; font-size: 8.3px;">
                <div><strong>Ref No:</strong> <span class="mono">{{ $refNo }}</span></div>
                <div><strong>Date Generated:</strong> {{ $generatedAt }}</div>
                <div><strong>Recorded Coordinates:</strong> {{ $stats['total_points'] }} points</div>
            </td>
        </tr>
    </table>

    <table class="info-grid">
        <tr>
            <td style="width: 28%;">
                <div class="info-label">Visitor Name</div>
                <div class="info-value">{{ $visitor['visitor_name'] }}</div>
            </td>
            <td style="width: 26%;">
                <div class="info-label">Host Resident</div>
                <div class="info-value">{{ $visitor['host_name'] }}</div>
            </td>
            <td style="width: 24%;">
                <div class="info-label">Destination</div>
                <div class="info-value">{{ $visitor['destination'] }}</div>
            </td>
            <td style="width: 22%;">
                <div class="info-label">Plate / Guard</div>
                <div class="info-value">{{ $visitor['plate_number'] }} / {{ $visitor['guard_name'] }}</div>
            </td>
        </tr>
        <tr>
            <td>
                <div class="info-label">Gate Entry Time</div>
                <div class="info-value">{{ $visitor['arrival_time'] }}</div>
            </td>
            <td>
                <div class="info-label">Arrived at House</div>
                <div class="info-value">{{ $visitor['house_arrived_at'] }}</div>
            </td>
            <td>
                <div class="info-label">Left House</div>
                <div class="info-value">{{ $visitor['left_house_at'] }}</div>
            </td>
            <td>
                <div class="info-label">Gate Exit Time</div>
                <div class="info-value">{{ $visitor['exit_time'] }}</div>
            </td>
        </tr>
    </table>

    <table class="summary-box">
        <tr>
            <td>
                <div class="summary-label">Total GPS Points</div>
                <div class="summary-value">{{ $stats['total_points'] }}</div>
            </td>
            <td>
                <div class="summary-label">Movement Logs</div>
                <div class="summary-value">{{ $stats['movements'] }}</div>
            </td>
            <td>
                <div class="summary-label">GPS Off Alerts</div>
                <div class="summary-value">{{ $stats['gps_off'] }}</div>
            </td>
            <td>
                <div class="summary-label">Stationary Pings</div>
                <div class="summary-value">{{ $stats['stationary'] }}</div>
            </td>
        </tr>
    </table>

    <table class="report-table">
        <thead>
            <tr>
                <th style="width: 26px; text-align: center;">#</th>
                <th style="width: 90px;">Date</th>
                <th style="width: 82px;">Timestamp</th>
                <th style="width: 130px;">Event</th>
                <th style="width: 95px; text-align: center;">Destination State</th>
                <th style="width: 95px; text-align: right;">Latitude</th>
                <th style="width: 95px; text-align: right;">Longitude</th>
            </tr>
        </thead>
        <tbody>
            @forelse($logs as $idx => $log)
                <tr>
                    <td style="text-align: center; font-weight: bold;">{{ $idx + 1 }}</td>
                    <td>{{ $log['date_formatted'] }}</td>
                    <td style="font-weight: bold;">{{ $log['time_formatted'] }}</td>
                    <td>
                        <span class="badge {{ $log['event_type'] === 'gps_off' ? 'badge-alert' : '' }}">
                            {{ $log['event_label'] }}
                        </span>
                    </td>
                    <td style="text-align: center;">
                        {{ $log['is_at_destination'] ? 'At / Visited House' : 'En Route' }}
                    </td>
                    <td class="mono" style="text-align: right;">{{ number_format($log['lat'], 6) }}</td>
                    <td class="mono" style="text-align: right;">{{ number_format($log['lng'], 6) }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="7" style="text-align: center; padding: 20px; font-style: italic;">
                        No GPS coordinate logs were recorded for this visitor.
                    </td>
                </tr>
            @endforelse
        </tbody>
    </table>

    <div class="footer">
        <div class="footer-left">
            Althesa Village Subdivision &bull; Official Visitor GPS Audit Report &bull; Generated from Subdivision Management System
        </div>
        <div class="footer-right">
            Confidential &bull; Internal Security Record
        </div>
    </div>
</body>
</html>
