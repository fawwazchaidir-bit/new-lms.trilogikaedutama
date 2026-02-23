{{-- CTA Button Component --}}
{{-- 
    Usage: @include('emails.components.button', ['url' => $url, 'text' => 'Mulai Belajar', 'icon' => '🚀'])
--}}

<table width="100%" cellspacing="0" cellpadding="0">
    <tr>
        <td align="center">
            <a href="{{ $url }}"
                style="background: linear-gradient(135deg, #4f46e5 0%, #7c3aed 100%); color: #ffffff; text-decoration: none; padding: 14px 40px; border-radius: 12px; font-size: 15px; font-weight: 700; display: inline-block; box-shadow: 0 4px 14px rgba(79, 70, 229, 0.4);">
                @if(isset($icon)){{ $icon }} @endif{{ $text }}
            </a>
        </td>
    </tr>
</table>
