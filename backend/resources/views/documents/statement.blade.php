<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<style>
  body { font-family: Arial, sans-serif; font-size: 12px; color: #111; margin: 0; padding: 24px; }
  h1   { font-size: 20px; margin: 0 0 4px; }
  .sub { color: #555; font-size: 11px; margin: 0 0 24px; }
  .grid { display: table; width: 100%; border-collapse: collapse; margin-bottom: 24px; }
  .row  { display: table-row; }
  .cell { display: table-cell; padding: 4px 8px; font-size: 11px; }
  .label { color: #666; width: 130px; }
  table { width: 100%; border-collapse: collapse; }
  thead th { background: #1e3a5f; color: #fff; padding: 8px 10px; text-align: left; font-size: 11px; text-transform: uppercase; letter-spacing: .5px; }
  tbody tr:nth-child(even) { background: #f4f7fb; }
  tbody td { padding: 7px 10px; border-bottom: 1px solid #e5e7eb; font-size: 11px; }
  .credit { color: #15803d; font-weight: bold; }
  .debit  { color: #dc2626; font-weight: bold; }
  .right  { text-align: right; }
  .summary { margin-top: 24px; border-top: 2px solid #1e3a5f; padding-top: 12px; }
  .summary td { padding: 4px 10px; font-size: 12px; }
  .footer { margin-top: 40px; font-size: 10px; color: #999; text-align: center; border-top: 1px solid #e5e7eb; padding-top: 12px; }
</style>
</head>
<body>

<h1>Account Statement</h1>
<p class="sub">Generated {{ now()->format('M j, Y \a\t g:i A') }}</p>

<div class="grid">
  <div class="row">
    <div class="cell label">Account Holder</div>
    <div class="cell">{{ $user->name }}</div>
    <div class="cell label">Account Number</div>
    <div class="cell">{{ $account->account_number }}</div>
  </div>
  <div class="row">
    <div class="cell label">Email</div>
    <div class="cell">{{ $user->email }}</div>
    <div class="cell label">Currency</div>
    <div class="cell">{{ $account->currency }}</div>
  </div>
  <div class="row">
    <div class="cell label">Statement Period</div>
    <div class="cell">{{ $from }} to {{ $to }}</div>
    <div class="cell label">Current Balance</div>
    <div class="cell"><strong>{{ $account->currency }} {{ number_format($account->balance, 2) }}</strong></div>
  </div>
</div>

<table>
  <thead>
    <tr>
      <th>Date</th>
      <th>Description</th>
      <th>Reference</th>
      <th>Type</th>
      <th class="right">Amount</th>
      <th class="right">Balance After</th>
    </tr>
  </thead>
  <tbody>
    @forelse ($transactions as $tx)
      <tr>
        <td>{{ $tx->created_at->format('M j, Y') }}</td>
        <td>{{ $tx->description ?? '—' }}</td>
        <td style="font-family: monospace; font-size: 10px; color:#555">{{ $tx->reference ?? '—' }}</td>
        <td class="{{ $tx->type }}">{{ ucfirst($tx->type) }}</td>
        <td class="right {{ $tx->type }}">
          {{ $tx->type === 'credit' ? '+' : '−' }}{{ number_format($tx->amount, 2) }}
        </td>
        <td class="right">{{ number_format($tx->balance_after, 2) }}</td>
      </tr>
    @empty
      <tr><td colspan="6" style="text-align:center; padding: 24px; color:#999;">No transactions in this period.</td></tr>
    @endforelse
  </tbody>
</table>

@if ($transactions->isNotEmpty())
<table class="summary">
  <tr>
    <td style="width:60%"></td>
    <td style="color:#555">Total Credits</td>
    <td class="right credit">+{{ number_format($transactions->where('type','credit')->sum('amount'), 2) }}</td>
  </tr>
  <tr>
    <td></td>
    <td style="color:#555">Total Debits</td>
    <td class="right debit">−{{ number_format($transactions->where('type','debit')->sum('amount'), 2) }}</td>
  </tr>
  <tr>
    <td></td>
    <td style="font-weight:bold">Net Movement</td>
    <td class="right" style="font-weight:bold">
      @php $net = $transactions->where('type','credit')->sum('amount') - $transactions->where('type','debit')->sum('amount') @endphp
      <span class="{{ $net >= 0 ? 'credit' : 'debit' }}">
        {{ $net >= 0 ? '+' : '−' }}{{ number_format(abs($net), 2) }}
      </span>
    </td>
  </tr>
</table>
@endif

<div class="footer">
  This is an automatically generated statement. For queries, contact support. &nbsp;|&nbsp; Document expires {{ $document->expires_at?->format('M j, Y') }}
</div>

</body>
</html>
