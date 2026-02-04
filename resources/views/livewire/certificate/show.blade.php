<style type="text/css">
    /* coba start */

    .footer {
        width: 100%;
        /* text-align: center; */
        /* font-size: 9pt; */
        color: #333;
        /* border-top: 1px solid #333; */
        /* padding-top: 5px; */
        padding-bottom: 40px;
        /* font-style: italic; */
    }

    /* coba end */
</style>

<page backimg="{{ public_path('img/bg-sertif.png') }}" backimgx="0" backimgy="0" backimgw="297mm" backimgh="210mm">

    <!-- <div style="font-family: 'times', serif; background-color: #fff; padding: 20px;"> -->
    @if($isValid && $certificate)
        {{-- Header --}}
        <table style="width: 100%; margin-top: 40px;" align="center">
            <tr>
                <td align="center">
                    <img src="{{ public_path('img/TE.png') }}" alt="Logo" style="height: 60px; margin-bottom: 15px;">
                </td>
            </tr>
            <tr>
                <td style="text-align: center;">
                    <h1
                        style="font-size: 24px; font-weight: bold; text-transform: uppercase; color: #8C1C1C; margin: 0; letter-spacing: 2px;">
                        CERTIFICATE OF COMPLETION
                    </h1>
                </td>
            </tr>
        </table>

        {{-- Recipient Info --}}
        <div align="center"
            style="font-style: italic; color: #64748b; font-size: 14px; margin-top: 20px; margin-bottom: 10px;">
            This certificate is awarded to
        </div>


        <div align="center" style="font-size: 28px; font-weight: bold; color: #8C1C1C;">
            {{ $certificate->user->name }}
        </div>

        <div align="center" style="font-style: italic; color: #64748b; font-size: 14px; margin-top: 20px;">
            For Successfully Completing a Course with the Title of
        </div>

        <h3 align="center" style="font-size: 22px; font-weight: bold; color: #1e293b; margin: 10px 0;">
            {{ $certificate->course->title }}
        </h3>

        @if($certificate->grade)
            <table align="center">
                <tr>
                    <td align="center" style="font-style: italic; color: #64748b;">With Results,</td>
                </tr>
                <tr>
                    <td align="center" style="font-size: 16px; font-weight: bold; color: #334155;">
                        "{{ $certificate->grade }}"</td>
                </tr>
            </table>
        @endif

        {{-- Footer Table --}}
        <page_footer>
            <div class="footer">
                <table style="width: 100%;">
                    <tr>
                        <td align="center" style="width: 30%;">
                            <div>
                                <div style="font-size: 10px; text-transform: uppercase; color: #94a3b8; font-weight: bold;">
                                    Nomor Sertifikat
                                </div>
                                <div style="font-size: 12px; color: #334155; font-weight: bold;">
                                    {{ $certificate->certificate_code }}
                                </div>
                            </div>
                            <div>
                                <div style="font-size: 10px; text-transform: uppercase; color: #94a3b8; font-weight: bold;">
                                    Tanggal Terbit
                                </div>
                                <div style="font-size: 12px; color: #334155; font-weight: bold; font-style: italic;">
                                    {{ $certificate->issued_at->translatedFormat('d F Y') }}
                                </div>
                            </div>
                        </td>

                        <td align="center" style="width: 30%;">
                            <div style="font-size: 14px; font-weight: bold; color: #1e293b;">
                                Direktur Utama<br>
                                Trilogika Edutama
                            </div>
                            <!-- <div align="center" style="font-size: 14px; font-weight: bold; color: #1e293b;">Direktur Utama
                                                                                        </div> -->
                            <!-- <div style="font-size: 10px; text-transform: uppercase; color: #64748b; margin-top: 2px;">
                                                                                        LMS Trilogika Edutama
                                                                                    </div> -->
                        </td>

                        <td align="center" style="width: 30%;">
                            <div>
                                {{-- Conditional QR Code for PDF vs Web --}}
                                @if(isset($isPdf) && $isPdf)
                                    <img src="data:image/png;base64, {{ base64_encode(QrCode::format('png')->size(100)->color(30, 41, 59)->generate(route('certificate.validate', $certificate->uuid))) }}"
                                        style="width: 70px; height: 70px;">
                                @else
                                    {!! QrCode::size(70)->color(30, 41, 59)->generate(route('certificate.validate', $certificate->uuid)) !!}
                                @endif
                            </div>
                            <div
                                style="font-size: 9px; text-transform: uppercase; color: #94a3b8; font-weight: bold; margin-top: 5px;">
                                Scan untuk validasi
                            </div>
                        </td>
                    </tr>
                </table>
            </div>
        </page_footer>
    @endif
</page>