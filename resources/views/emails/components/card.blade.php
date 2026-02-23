{{-- Info Card Component --}}
{{-- 
    Usage: @component('emails.components.card', ['title' => 'Course Details', 'icon' => '📚'])
        <p>Content here</p>
    @endcomponent
--}}

<table width="100%" cellspacing="0" cellpadding="0" style="background-color: #f8fafc; border-radius: 12px; overflow: hidden;" class="dark-bg-highlight">
    @if(isset($title))
        {{-- Card Header --}}
        <tr>
            <td style="padding: 16px 20px 8px;">
                <p style="color: #94a3b8; font-size: 11px; text-transform: uppercase; letter-spacing: 1px; margin: 0; font-weight: 600;" class="dark-text-muted">
                    @if(isset($icon)){{ $icon }} @endif{{ $title }}
                </p>
            </td>
        </tr>
    @endif

    {{-- Card Content --}}
    <tr>
        <td style="padding: {{ isset($title) ? '0' : '16px' }} 20px 16px;">
            {{ $slot }}
        </td>
    </tr>
</table>
