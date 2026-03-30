{{-- Status Badge Component --}}
{{-- 
    Usage: @include('emails.components.badge', ['type' => 'success', 'text' => 'Pembayaran Berhasil'])
    Types: success, warning, info, error
--}}

@php
    $styles = [
        'success' => [
            'bg' => '#ecfdf5',
            'border' => '#a7f3d0',
            'text' => '#059669',
            'icon' => '✅'
        ],
        'warning' => [
            'bg' => '#fef3c7',
            'border' => '#fcd34d',
            'text' => '#d97706',
            'icon' => '⚠️'
        ],
        'info' => [
            'bg' => '#dbeafe',
            'border' => '#93c5fd',
            'text' => '#2563eb',
            'icon' => 'ℹ️'
        ],
        'error' => [
            'bg' => '#fee2e2',
            'border' => '#fca5a5',
            'text' => '#dc2626',
            'icon' => '❌'
        ]
    ];
    
    $badgeType = $type ?? 'info';
    $style = $styles[$badgeType] ?? $styles['info'];
@endphp

<table width="100%" cellspacing="0" cellpadding="0" style="margin-top: -15px;">
    <tr>
        <td align="center">
            <div style="background-color: {{ $style['bg'] }}; border: 2px solid {{ $style['border'] }}; border-radius: 50px; padding: 10px 28px; display: inline-block;" class="dark-bg-highlight dark-border">
                <span style="color: {{ $style['text'] }}; font-size: 14px; font-weight: 700;" class="dark-text-primary">
                    {{ $style['icon'] }} {{ $text }}
                </span>
            </div>
        </td>
    </tr>
</table>
