<?php

namespace App\Http\Controllers;

use App\Models\FinancingRecord;
use App\Models\BuyerMasterList;
use App\Enums\FinancingStatus;
use App\Services\PaymentRecorder;
use Illuminate\Http\Request;

class FinancingRecordController extends Controller
{
    public function index(Request $request)
    {
        $query = FinancingRecord::with(['buyerMasterList', 'lot'])
            ->withActiveDownpayment();

        // Filtering
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }
        if ($request->filled('search')) {
            $search = $request->search;
            $query->whereHas('buyerMasterList.user', function($q) use ($search) {
                $q->where('first_name', 'like', "%{$search}%")
                  ->orWhere('last_name', 'like', "%{$search}%");
            });
        }
        if ($request->filled('block')) {
            $query->whereHas('lot', function ($q) use ($request) {
                $q->where('block', $request->input('block'));
            });
        }

        $records = $query->orderByDesc('created_at')->orderByDesc('id')->paginate(15)->withQueryString();
        $blocks = \App\Models\Lot::query()
            ->whereIn('id', FinancingRecord::withActiveDownpayment()->select('lot_id'))
            ->whereNotNull('block')
            ->distinct()
            ->orderBy('block')
            ->pluck('block');

        // Graphs Data
        $statusCounts = [
            'Pending' => FinancingRecord::where('status', 'Pending')->withActiveDownpayment()->count(),
            'Processing' => FinancingRecord::where('status', 'Processing')->withActiveDownpayment()->count(),
            'Released' => FinancingRecord::where('status', 'Released')->withActiveDownpayment()->count(),
            'Cleared' => FinancingRecord::where('status', 'Cleared')->withActiveDownpayment()->count(),
        ];

        $linked = FinancingRecord::withActiveDownpayment();
        $totalReceivables = (clone $linked)->sum('receivables');
        $totalPaid = (clone $linked)->sum('amount_paid');
        $totalBalances = (clone $linked)->sum('balance');

        $eligibleBuyers = $this->eligibleDownpaymentContracts();

        return view('admin.financing.index', compact('records', 'blocks', 'statusCounts', 'totalReceivables', 'totalPaid', 'totalBalances', 'eligibleBuyers'));
    }

    private function eligibleDownpaymentContracts()
    {
        $existingPairs = FinancingRecord::select('buyer_id', 'lot_id')
            ->get()
            ->map(fn ($f) => $f->buyer_id . ':' . $f->lot_id)
            ->flip();

        return \App\Models\Reservation::with(['buyerMasterList', 'lot', 'downpayments'])
            ->where('status', '!=', \App\Enums\ReservationStatus::Cancelled->value)
            ->whereHas('downpayments')
            ->whereNotNull('buyer_id')
            ->whereNotNull('lot_id')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get()
            ->filter(fn ($res) => $res->buyerMasterList && ! $existingPairs->has($res->buyer_id . ':' . $res->lot_id))
            ->map(function ($res) {
                $b = $res->buyerMasterList;
                return [
                    'id' => $b->id,
                    'lot_id' => $res->lot_id,
                    'first_name' => $b->first_name,
                    'middle_name' => $b->middle_name,
                    'last_name' => $b->last_name,
                    'email' => $b->email,
                    'contact_number' => $b->contact_number,
                    'block_no' => $res->lot?->block ?? 'N/A',
                    'lot_no' => $res->lot?->lot_number ?? 'N/A',
                    'reservations' => [[
                        'id' => $res->id,
                        'status' => $res->status,
                        'lot' => $res->lot ? [
                            'id' => $res->lot->id,
                            'block' => $res->lot->block,
                            'lot_number' => $res->lot->lot_number,
                        ] : null,
                    ]],
                ];
            })
            ->values();
    }

    public function create()
    {
        $buyers = $this->eligibleDownpaymentContracts();

        return view('admin.financing.create', compact('buyers'));
    }

    public function store(Request $request)
    {
        $buyer = BuyerMasterList::findOrFail($request->buyer_id);

        $reservationQuery = \App\Models\Reservation::with(['lot', 'downpayments'])
            ->where('buyer_id', $buyer->id)
            ->where('status', '!=', \App\Enums\ReservationStatus::Cancelled->value)
            ->whereHas('downpayments')
            ->whereNotNull('lot_id');

        if ($request->filled('lot_id')) {
            $reservationQuery->where('lot_id', (int) $request->input('lot_id'));
        } else {
            $existingLotIds = FinancingRecord::where('buyer_id', $buyer->id)->pluck('lot_id')->filter()->all();
            if (! empty($existingLotIds)) {
                $reservationQuery->whereNotIn('lot_id', $existingLotIds);
            }
        }

        $reservation = $reservationQuery->orderByDesc('created_at')->orderByDesc('id')->first();

        if (! $reservation || ! $reservation->lot_id) {
            return back()->with('error', 'No eligible active downpayment lot found for this buyer.');
        }

        $lotId = $reservation->lot_id;

        if (FinancingRecord::where('buyer_id', $buyer->id)->where('lot_id', $lotId)->exists()) {
            return back()->with('error', 'This buyer already has a financing record for that Block & Lot.');
        }

        $dp = $reservation->downpayments->sortByDesc('id')->first();
        $contractPrice = (float) ($reservation->lot?->contract_price ?? 0);
        $netDp = $dp ? ((float) $dp->amount + (float) $dp->balance) : 0.0;
        $equity = round($netDp + (float) ($reservation->amount ?? 0), 2);
        $amtDueForFinancing = max(0, round($contractPrice - $equity, 2));

        FinancingRecord::create([
            'buyer_id' => $buyer->id,
            'lot_id' => $lotId,
            'contract_price' => $contractPrice,
            'total_consideration' => $contractPrice,
            'paid_by_vendee_equity' => $equity,
            'mbrdc_amt_due_for_financing' => $amtDueForFinancing,
            'receivables' => $amtDueForFinancing,
            'amount_paid' => 0,
            'balance' => $amtDueForFinancing,
            'status' => FinancingStatus::Pending->value,
        ]);

        return redirect()->route('financing.index')->with('success', 'Financing Record Created.');
    }

    public function show($id)
    {
        $record = FinancingRecord::with([
            'buyerMasterList',
            'lot',
            'payments' => fn ($q) => $q->orderByDesc('payment_date')->orderByDesc('id'),
        ])->findOrFail($id);
        return view('admin.financing.show', compact('record'));
    }

    public function update(Request $request, $id)
    {
        $record = FinancingRecord::findOrFail($id);

        $moneyFields = [
            'contract_price', 'mbrdc_add_fees', 'other_exp_annotation', 'improvements_fee',
            'paid_by_vendee_equity', 'mbrdc_turn_over_fee', 'loan_release', 'loan_base',
            'monthly_amortization', 'inspection_fee', 'retention_fee', 'sri_mri',
            'pag_ibig_non_life', 'interim_mri', 'net_loan_proceeds',
        ];
        $loanOnlyFields = [
            'loan_release', 'loan_base', 'monthly_amortization', 'inspection_fee',
            'retention_fee', 'sri_mri', 'pag_ibig_non_life', 'interim_mri',
        ];
        $normalized = [];
        foreach ($moneyFields as $field) {
            if (! $request->exists($field)) {
                continue;
            }
            $raw = $request->input($field);
            if (is_string($raw)) {
                $raw = str_replace(',', '', trim($raw));
            }
            $normalized[$field] = ($raw === null || $raw === '') ? 0 : $raw;
        }
        $loanTerm = $request->input('loan_term');
        if (is_string($loanTerm)) {
            $loanTerm = trim($loanTerm);
        }
        if ($loanTerm === null || $loanTerm === '') {
            $normalized['loan_term'] = null;
        }
        if ($request->input('financing_method') === 'Cash') {
            foreach ($loanOnlyFields as $field) {
                $normalized[$field] = 0;
            }
            $normalized['loan_term'] = null;
        }
        $request->merge($normalized);

        $request->validate([
            'status' => ['nullable', \Illuminate\Validation\Rule::in(FinancingStatus::values())],
            'financing_method' => 'nullable|string|max:50',
            'loan_base' => 'nullable|numeric|min:0',
            'loan_term' => 'nullable|integer|min:0|max:100',
            'monthly_amortization' => 'nullable|numeric|min:0',
            'paid_by_vendee_equity' => 'nullable|numeric|min:0',
            'contract_price' => 'nullable|numeric|min:0',
            'mbrdc_add_fees' => 'nullable|numeric|min:0',
            'other_exp_annotation' => 'nullable|numeric|min:0',
            'improvements_fee' => 'nullable|numeric|min:0',
            'mbrdc_turn_over_fee' => 'nullable|numeric|min:0',
            'loan_release' => 'nullable|numeric|min:0',
            'inspection_fee' => 'nullable|numeric|min:0',
            'retention_fee' => 'nullable|numeric|min:0',
            'sri_mri' => 'nullable|numeric|min:0',
            'pag_ibig_non_life' => 'nullable|numeric|min:0',
            'interim_mri' => 'nullable|numeric|min:0',
        ]);
        
        $data = $request->all();
        if (($data['financing_method'] ?? '') === '') {
            $data['financing_method'] = null;
        }
        
        // Calculate Base Financials
        $contractPrice = $data['contract_price'] ?? $record->contract_price;
        $mbrdcAddFees = $data['mbrdc_add_fees'] ?? $record->mbrdc_add_fees;
        $otherExp = $data['other_exp_annotation'] ?? $record->other_exp_annotation;
        $improvementsFee = $data['improvements_fee'] ?? $record->improvements_fee;
        $equity = $data['paid_by_vendee_equity'] ?? $record->paid_by_vendee_equity;
        
        $data['total_consideration'] = $contractPrice + $mbrdcAddFees + $otherExp + $improvementsFee;
        $data['mbrdc_amt_due_for_financing'] = $data['total_consideration'] - $equity;

        // Retention/Conversion is only deducted while it is on hold (Pag-IBIG/bank hold)
        $retentionOnHold = filter_var($request->input('retention_on_hold', $record->retention_on_hold), FILTER_VALIDATE_BOOLEAN);
        $data['retention_on_hold'] = $retentionOnHold;

        // Auto Calculate Totals
        $totalDeductions = 
            ($data['inspection_fee'] ?? 0) + 
            ($retentionOnHold ? ($data['retention_fee'] ?? 0) : 0) +
            ($data['sri_mri'] ?? 0) +
            ($data['pag_ibig_non_life'] ?? 0) +
            ($data['interim_mri'] ?? 0);
            
        $data['total_amt_due'] = $totalDeductions;
        
        if (isset($data['loan_release'])) {
            $data['net_loan_proceeds'] = $data['loan_release'] - $totalDeductions;
            // Balance = total amount for financing minus gross loan released by Pag-IBIG/bank
            $data['receivables'] = max(0, $data['mbrdc_amt_due_for_financing'] - $data['loan_release'] + ($data['additional_bill_of_materials'] ?? 0) + ($data['mbrdc_turn_over_fee'] ?? 0));
            $data['balance'] = max(0, $data['receivables'] - $record->amount_paid);
        }

        if (isset($data['status']) && $data['status'] == FinancingStatus::Released->value && !$record->loan_release_date) {
            $data['loan_release_date'] = now();
        }

        $record->update($data);

        return redirect()->route('financing.show', $id)->with('success', 'Updated Successfully');
    }
    
    public function recordPayment(Request $request, $id, PaymentRecorder $recorder)
    {
        $record = FinancingRecord::findOrFail($id);
        $amount = $request->input('amount');
        if (is_string($amount)) {
            $amount = str_replace(',', '', trim($amount));
        }
        $request->merge(['amount' => $amount]);
        $request->validate([
            'amount' => 'required|numeric|min:0.01|max:'.(float) $record->balance,
        ]);

        $rawDate = $request->input('payment_date');
        $paidAt = now();
        if ($rawDate) {
            $parsed = \Carbon\Carbon::parse($rawDate);
            if (strlen(trim($rawDate)) <= 10) {
                $parsed->setTime(now()->hour, now()->minute, now()->second);
            }
            $paidAt = $parsed;
        }

        $recorder->recordFinancingPayment($record, (float) $request->amount, 'Office Payment', null, null, $paidAt);

        return back()->with('success', 'Payment Recorded');
    }

    public function downloadReceipt($paymentId)
    {
        $hist = \Illuminate\Support\Facades\DB::table('payments')
            ->where('id', $paymentId)
            ->whereNotNull('financing_record_id')
            ->whereNull('deleted_at')
            ->first();

        if (!$hist) {
            abort(404, 'Payment record not found.');
        }

        $fin = FinancingRecord::with(['buyerMasterList', 'lot'])->findOrFail($hist->financing_record_id);
        $buyer = $fin->buyerMasterList;

        $pdf = app('dompdf.wrapper');
        $pdf->setPaper('a4', 'portrait');
        $pdf->loadView('buyer.receipt_pdf', compact('hist', 'buyer', 'fin'));
        return $pdf->stream('Receipt_Financing_' . $hist->id . '.pdf');
    }

    public function reportPdf(Request $request)
    {
        $status = $request->input('status', 'all');
        $block = $request->input('block', 'all');
        $sort = $request->input('sort', 'name_asc');
        $download = $request->boolean('download');

        $query = FinancingRecord::with(['buyerMasterList', 'lot'])
            ->withActiveDownpayment();

        if ($status && strtolower($status) !== 'all') {
            $query->where('status', $status);
        }

        if ($block && strtolower((string) $block) !== 'all') {
            $query->whereHas('lot', function ($q) use ($block) {
                $q->where('block', $block);
            });
        }

        $mapped = $query->get()->map(function ($rec) {
            $buyer = $rec->buyerMasterList;
            $fullName = trim(implode(' ', array_filter([
                $buyer?->first_name,
                $buyer?->middle_name,
                $buyer?->last_name,
            ])));

            return [
                'id' => $rec->id,
                'buyer' => $fullName ?: 'N/A',
                'block' => $rec->lot?->block ?? 'N/A',
                'lot' => $rec->lot?->lot_number ?? 'N/A',
                'method' => $rec->financing_method ?: '—',
                'contract_price' => (float) ($rec->contract_price ?? 0),
                'equity' => (float) ($rec->paid_by_vendee_equity ?? 0),
                'loan_release' => (float) ($rec->loan_release ?? 0),
                'receivables' => (float) ($rec->receivables ?? 0),
                'amount_paid' => (float) ($rec->amount_paid ?? 0),
                'balance' => (float) ($rec->balance ?? 0),
                'status' => $rec->status ?: 'Pending',
                'created_at' => $rec->created_at,
            ];
        });

        $sorted = match ($sort) {
            'name_desc' => $mapped->sortByDesc('buyer', SORT_NATURAL | SORT_FLAG_CASE),
            'contract_desc' => $mapped->sortByDesc('contract_price'),
            'contract_asc' => $mapped->sortBy('contract_price'),
            'balance_desc' => $mapped->sortByDesc('balance'),
            'balance_asc' => $mapped->sortBy('balance'),
            'paid_desc' => $mapped->sortByDesc('amount_paid'),
            'date_asc' => $mapped->sortBy(fn ($r) => $r['created_at']?->timestamp ?? 0),
            'date_desc' => $mapped->sortByDesc(fn ($r) => $r['created_at']?->timestamp ?? 0),
            'id_asc' => $mapped->sortBy('id'),
            'id_desc' => $mapped->sortByDesc('id'),
            default => $mapped->sortBy('buyer', SORT_NATURAL | SORT_FLAG_CASE),
        };

        $recordsArr = $sorted->values()->toArray();

        $stats = [
            'total' => count($recordsArr),
            'total_contract_price' => collect($recordsArr)->sum('contract_price'),
            'total_receivables' => collect($recordsArr)->sum('receivables'),
            'total_paid' => collect($recordsArr)->sum('amount_paid'),
            'total_balance' => collect($recordsArr)->sum('balance'),
            'cleared' => collect($recordsArr)->where('status', 'Cleared')->count(),
        ];

        $sortLabels = [
            'name_asc' => 'Alphabetical (Name A-Z)',
            'name_desc' => 'Alphabetical (Name Z-A)',
            'contract_desc' => 'Contract Price (Highest First)',
            'contract_asc' => 'Contract Price (Lowest First)',
            'balance_desc' => 'Shortfall Balance (Highest First)',
            'balance_asc' => 'Shortfall Balance (Lowest First)',
            'paid_desc' => 'Amount Paid (Highest First)',
            'date_asc' => 'Date Created (Earliest to Latest)',
            'date_desc' => 'Date Created (Latest to Earliest)',
            'id_asc' => 'Record ID (Ascending)',
            'id_desc' => 'Record ID (Descending)',
        ];
        $sortLabel = $sortLabels[$sort] ?? 'Alphabetical (Name A-Z)';

        $pdf = app('dompdf.wrapper');
        $pdf->setPaper('a4', 'landscape');
        $pdf->loadView('admin.financing.report_pdf', [
            'records' => $recordsArr,
            'stats' => $stats,
            'status' => $status,
            'block' => $block,
            'sort' => $sort,
            'sortLabel' => $sortLabel,
            'generatedAt' => now()->format('F d, Y - h:i A'),
            'refNo' => 'REP-FIN-' . date('Ymd-His'),
        ]);

        $fileName = 'Financing_Report_' . date('Y-m-d') . '.pdf';
        return $download ? $pdf->download($fileName) : $pdf->stream($fileName);
    }
}
