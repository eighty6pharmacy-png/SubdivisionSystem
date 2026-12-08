<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Loan &amp; Financing Ledger Report</title>
    <style>
        @page {
            size: a4 landscape;
            margin: 10mm 12mm 10mm 12mm;
        }
        body {
            font-family: 'DejaVu Sans', sans-serif;
            color: #000000;
            background: #ffffff;
            font-size: 9.5px;
            line-height: 1.3;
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
            vertical-align: middle;
            font-size: 9px;
            color: #000000;
        }
        .report-title {
            font-size: 13px;
            font-weight: bold;
            color: #000000;
            text-transform: uppercase;
            letter-spacing: 0.3px;
        }
        .scope-badge {
            color: #000000;
            font-weight: bold;
            font-size: 8.5px;
            margin-top: 2px;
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
            font-size: 7.5px;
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
            padding: 6px 5px;
            text-align: left;
            border: 1px solid #000000;
        }
        .report-table td {
            padding: 5px 5px;
            font-size: 8px;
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
            font-size: 7px;
            font-weight: bold;
            text-transform: uppercase;
            text-align: center;
            border: 1px solid #000000;
        }
        .badge-active {
            background: #ffffff;
            color: #000000;
        }
        .badge-cleared {
            background: #e5e5e5;
            color: #000000;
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

    <!-- Official Masthead (Pure Monochrome) -->
    <div class="header">
        <h1>Althesa Village Subdivision</h1>
        <p>Zone 1, Tagbong, Pili, Camarines Sur, 4418 &bull; Management &amp; Administrative Office</p>
        <p class="sub-header">Financial Services &amp; Loan Financing Division &bull; Official Registry System</p>
    </div>

    <!-- Document Information Bar -->
    <table class="meta-bar">
        <tr>
            <td style="width: 60%;">
                <div class="report-title">Loan &amp; Additional Fees Tracking Report</div>
                <div class="scope-badge">
                    Status: {{ (!$status || strtolower($status) === 'all') ? 'All Statuses' : ucfirst($status) }} &bull; Block: {{ (!$block || strtolower((string) $block) === 'all') ? 'All Blocks' : ('Block ' . $block) }} &bull; Sorted: {{ $sortLabel ?? 'Alphabetical (Name A-Z)' }}
                </div>
            </td>
            <td style="width: 40%; text-align: right; color: #000000; font-size: 8.5px;">
                <div><strong>Ref No:</strong> <span style="font-family: monospace;">{{ $refNo }}</span></div>
                <div><strong>Date Generated:</strong> {{ $generatedAt }}</div>
                <div><strong>Total Records:</strong> {{ count($records) }} financing records</div>
            </td>
        </tr>
    </table>

    <!-- Executive Summary Metrics (Black & White) -->
    <table class="summary-box">
        <tr>
            <td>
                <div class="summary-label">Total Records</div>
                <div class="summary-value">{{ $stats['total'] }}</div>
            </td>
            <td>
                <div class="summary-label">Total Contract Price</div>
                <div class="summary-value">₱{{ number_format($stats['total_contract_price'], 2) }}</div>
            </td>
            <td>
                <div class="summary-label">Total Receivables</div>
                <div class="summary-value">₱{{ number_format($stats['total_receivables'], 2) }}</div>
            </td>
            <td>
                <div class="summary-label">Total Paid</div>
                <div class="summary-value">₱{{ number_format($stats['total_paid'], 2) }}</div>
            </td>
            <td>
                <div class="summary-label">Remaining Balance</div>
                <div class="summary-value">₱{{ number_format($stats['total_balance'], 2) }}</div>
            </td>
            <td>
                <div class="summary-label">Cleared</div>
                <div class="summary-value">{{ $stats['cleared'] }}</div>
            </td>
        </tr>
    </table>

    <!-- Full Database Table (Black & White) -->
    <table class="report-table">
        <thead>
            <tr>
                <th style="width: 22px; text-align: center;">#</th>
                <th style="width: 50px; text-align: center;">FIN ID</th>
                <th style="width: 130px;">Buyer Full Name</th>
                <th style="width: 78px;">Property Lot</th>
                <th style="width: 65px; text-align: center;">Method</th>
                <th style="width: 82px; text-align: right;">Contract Price</th>
                <th style="width: 75px; text-align: right;">Equity</th>
                <th style="width: 78px; text-align: right;">Receivables</th>
                <th style="width: 75px; text-align: right;">Paid</th>
                <th style="width: 78px; text-align: right;">Shortfall Bal.</th>
                <th style="width: 62px; text-align: center;">Status</th>
            </tr>
        </thead>
        <tbody>
            @forelse($records as $index => $r)
                <tr>
                    <td style="text-align: center; color: #000000; font-weight: bold;">{{ $index + 1 }}</td>
                    <td style="text-align: center; font-family: monospace; font-weight: bold; color: #000000;">FIN-{{ $r['id'] }}</td>
                    <td style="font-weight: bold; color: #000000;">{{ $r['buyer'] }}</td>
                    <td style="font-weight: bold; color: #000000;">
                        @if($r['block'] !== 'N/A')
                            Blk {{ $r['block'] }}, Lot {{ $r['lot'] }}
                        @else
                            Unassigned
                        @endif
                    </td>
                    <td style="text-align: center; color: #000000;">{{ $r['method'] }}</td>
                    <td style="text-align: right;">₱{{ number_format((float) $r['contract_price'], 2) }}</td>
                    <td style="text-align: right;">₱{{ number_format((float) $r['equity'], 2) }}</td>
                    <td style="text-align: right;">₱{{ number_format((float) $r['receivables'], 2) }}</td>
                    <td style="text-align: right; font-weight: bold;">₱{{ number_format((float) $r['amount_paid'], 2) }}</td>
                    <td style="text-align: right; font-weight: bold;">₱{{ number_format((float) $r['balance'], 2) }}</td>
                    <td style="text-align: center;">
                        <span class="badge {{ strtolower($r['status']) === 'cleared' ? 'badge-cleared' : 'badge-active' }}">
                            {{ strtoupper($r['status']) }}
                        </span>
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="11" style="text-align: center; padding: 20px; color: #000000; font-style: italic;">
                        No financing records found matching the specified report criteria.
                    </td>
                </tr>
            @endforelse
        </tbody>
    </table>

    <!-- Clean Footer -->
    <div class="footer">
        <div class="footer-left">
            Althesa Village Subdivision &bull; Official Database Report &bull; Generated from Subdivision Management System
        </div>
        <div class="footer-right">
            Confidential &bull; Internal Use Only
        </div>
    </div>

</body>
</html>
