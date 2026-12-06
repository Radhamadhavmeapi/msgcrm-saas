<!DOCTYPE html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width"><meta name="robots" content="noindex"><title>Unsubscribe · MsgCRM</title></head>
<body style="margin:0;padding:48px 16px;background:#f3f6f4;font-family:-apple-system,Segoe UI,Roboto,Arial,sans-serif;color:#1f2937">
<div style="max-width:460px;margin:0 auto;background:#fff;border:1px solid #e5ebe7;border-radius:12px;padding:28px;text-align:center">
  <img src="/brand/msgcrm-logo.svg" alt="MsgCRM" width="130" style="margin-bottom:18px">
@if ($done)
  <h1 style="font-size:20px;margin:0 0 8px">You're unsubscribed</h1>
  <p style="margin:0;color:#475569">We won't send setup or onboarding e-mails to {{ $email }} any more. Account and payment e-mails (like invoices and password resets) still arrive.</p>
@else
  <h1 style="font-size:20px;margin:0 0 8px">Unsubscribe from MsgCRM e-mails?</h1>
  <p style="margin:0 0 20px;color:#475569">You'll stop getting setup and onboarding e-mails at {{ $email }}.</p>
  <form method="POST" action="{{ request()->fullUrl() }}">@csrf
    <button type="submit" style="background:#16a34a;color:#fff;border:0;border-radius:8px;padding:11px 20px;font-weight:600;font-size:15px;cursor:pointer">Unsubscribe</button>
  </form>
@endif
</div>
</body></html>
