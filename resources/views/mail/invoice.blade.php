<!DOCTYPE html>
<html>
<body style="font-family: Arial, sans-serif; font-size: 14px; color: #1f2937; line-height: 1.6;">
    {!! nl2br(e($body)) !!}
    @if (! empty($portalUrl))
        <p style="margin-top: 20px;"><a href="{{ $portalUrl }}" style="color: #1d4ed8;">View all your invoices and statements online</a></p>
    @endif
    <p style="margin-top: 24px; font-size: 12px; color: #6b7280;">The invoice is attached as a PDF. Sent by {{ $company->name }} using KhataFlow.</p>
</body>
</html>
