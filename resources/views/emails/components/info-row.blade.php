{{-- Info Row Component --}}
{{-- 
    Usage: @include('emails.components.info-row', ['label' => 'Date', 'value' => '23 Feb 2026'])
--}}

<table width="100%" cellspacing="0" cellpadding="0" style="border: 1px solid #e2e8f0; border-radius: 12px; overflow: hidden;" class="dark-border">
    <tr>
        <td style="padding: 14px 20px; border-bottom: 1px solid #f1f5f9;" class="dark-border dark-bg-highlight">
            <table width="100%" cellspacing="0" cellpadding="0">
                <tr>
                    <td style="color: #64748b; font-size: 13px;" class="dark-text-secondary">{{ $label }}</td>
                    <td align="right" style="color: #1e293b; font-size: 13px; font-weight: 600;" class="dark-text-primary">
                        {{ $value }}
                    </td>
                </tr>
            </table>
        </td>
    </tr>
</table>
