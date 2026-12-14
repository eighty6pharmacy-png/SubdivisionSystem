<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
</head>
<body style="margin: 0; padding: 0; background-color: #f1f5f9; font-family: 'Segoe UI', 'Helvetica Neue', Arial, sans-serif;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background-color: #f1f5f9; padding: 40px 20px;">
        <tr>
            <td align="center">
                <table role="presentation" width="600" cellpadding="0" cellspacing="0" style="background: #ffffff; border-radius: 20px; overflow: hidden; box-shadow: 0 10px 40px rgba(0,0,0,0.08);">

                    <!-- Header Banner -->
                    <tr>
                        <td style="background: linear-gradient(135deg, #7f1d1d 0%, #b91c1c 55%, #ef4444 100%); padding: 36px 40px 30px 40px; text-align: center;">
                            <div style="font-size: 12px; font-weight: 700; color: #fecaca; text-transform: uppercase; letter-spacing: 3px; margin-bottom: 8px;">New Incident Report</div>
                            <h1 style="margin: 0; font-size: 24px; font-weight: 800; color: #ffffff; line-height: 1.3;">{{ $incident->subject }}</h1>
                            <div style="margin-top: 16px;">
                                <span style="display: inline-block; padding: 6px 16px; background: rgba(255,255,255,0.16); border: 1px solid rgba(255,255,255,0.28); border-radius: 99px; font-size: 12px; font-weight: 700; color: #ffffff; text-transform: uppercase; letter-spacing: 1px; margin-right: 6px;">{{ $referenceId }}</span>
                                <span style="display: inline-block; padding: 6px 16px; background: rgba(255,255,255,0.16); border: 1px solid rgba(255,255,255,0.28); border-radius: 99px; font-size: 12px; font-weight: 700; color: #fee2e2; text-transform: uppercase; letter-spacing: 1px;">{{ $incident->type }}</span>
                            </div>
                        </td>
                    </tr>

                    <!-- Description -->
                    <tr>
                        <td style="padding: 32px 40px 18px 40px;">
                            <p style="margin: 0 0 8px 0; font-size: 12px; font-weight: 700; color: #dc2626; text-transform: uppercase; letter-spacing: 1px;">Incident Details</p>
                            <div style="font-size: 15px; color: #334155; line-height: 1.75; background: #fef2f2; border-left: 4px solid #dc2626; padding: 18px 22px; border-radius: 0 12px 12px 0;">
                                {!! nl2br(e($incident->description)) !!}
                            </div>
                        </td>
                    </tr>

                    <!-- Reporter & Metadata -->
                    <tr>
                        <td style="padding: 10px 40px 24px 40px;">
                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background: #f8fafc; border-radius: 12px; border: 1px solid #e2e8f0;">
                                <tr>
                                    <td style="padding: 16px 20px; width: 50%; vertical-align: top;">
                                        <div style="font-size: 11px; font-weight: 700; color: #64748b; text-transform: uppercase; letter-spacing: 1px;">Reported By</div>
                                        <div style="font-size: 14px; font-weight: 700; color: #0f172a; margin-top: 4px;">{{ $reporterName }}</div>
                                        @if($lotLabel)
                                            <div style="font-size: 12px; color: #475569; margin-top: 2px;">{{ $lotLabel }}</div>
                                        @endif
                                        <div style="font-size: 12px; color: #475569; margin-top: 2px;">Contact: {{ $reporterContact }}</div>
                                    </td>
                                    <td style="padding: 16px 20px; width: 50%; text-align: right; vertical-align: top;">
                                        <div style="font-size: 11px; font-weight: 700; color: #64748b; text-transform: uppercase; letter-spacing: 1px;">Date &amp; Time Reported</div>
                                        <div style="font-size: 14px; font-weight: 700; color: #0f172a; margin-top: 4px;">{{ $reportedAt }}</div>
                                        @if($photoCount > 0 || $hasVideo)
                                            <div style="font-size: 12px; color: #b91c1c; font-weight: 600; margin-top: 6px;">
                                                Attachments:
                                                @if($photoCount > 0)
                                                    {{ $photoCount }} photo{{ $photoCount > 1 ? 's' : '' }}
                                                @endif
                                                @if($photoCount > 0 && $hasVideo)
                                                    &bull;
                                                @endif
                                                @if($hasVideo)
                                                    1 video
                                                @endif
                                            </div>
                                        @endif
                                    </td>
                                </tr>
                            </table>
                        </td>
                    </tr>

                    <!-- Action Button -->
                    <tr>
                        <td style="padding: 0 40px 32px 40px; text-align: center;">
                            <a href="{{ $incidentUrl }}" style="display: inline-block; background: #dc2626; color: #ffffff; text-decoration: none; font-size: 14px; font-weight: 700; padding: 14px 28px; border-radius: 10px; letter-spacing: 0.3px;">Review &amp; Take Action</a>
                        </td>
                    </tr>

                    <!-- Divider -->
                    <tr>
                        <td style="padding: 0 40px;">
                            <div style="border-top: 1px solid #e2e8f0;"></div>
                        </td>
                    </tr>

                    <!-- Footer -->
                    <tr>
                        <td style="padding: 24px 40px 32px 40px; text-align: center;">
                            <div style="font-size: 14px; font-weight: 700; color: #0f172a; margin-bottom: 4px;">Althesa Subdivision</div>
                            <div style="font-size: 12px; color: #94a3b8; line-height: 1.5;">Community Management Office<br>&copy; {{ date('Y') }} Althesa Subdivision. All rights reserved.</div>
                            <div style="margin-top: 16px; font-size: 11px; color: #cbd5e1;">This is an automated incident alert. Please log in to the Admin Portal to respond.</div>
                        </td>
                    </tr>

                </table>
            </td>
        </tr>
    </table>
</body>
</html>
