@php
    $levelColors = ['warning' => '#f59e0b', 'notice' => '#3b82f6', 'info' => '#3b82f6', 'debug' => '#6b7280'];
    $accent = $levelColors[$error->getLevel()] ?? '#dc2626';
    $title = $error->getTitle() ?: 'Error Report';
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }}</title>
</head>
<body style="margin:0; padding:0; background:#f3f4f6; font-family:-apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif; color:#1f2937;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f3f4f6; padding:24px 0;">
    <tr>
        <td align="center">
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:720px; background:#ffffff; border-radius:8px; overflow:hidden; border-top:4px solid {{ $accent }};">
                <tr>
                    <td style="padding:24px 28px 8px;">
                        <div style="font-size:12px; letter-spacing:.06em; text-transform:uppercase; color:{{ $accent }}; font-weight:bold;">
                            {{ $error->getLevel() }}
                        </div>
                        <h1 style="margin:6px 0 0; font-size:20px; line-height:1.35; color:#111827; word-break:break-word;">{{ $title }}</h1>
                    </td>
                </tr>

                @if ($error->getMessage())
                <tr>
                    <td style="padding:12px 28px;">
                        <div style="background:#f9fafb; border:1px solid #e5e7eb; border-radius:6px; padding:14px 16px; font-size:15px; line-height:1.5; white-space:pre-wrap; word-break:break-word;">{{ $error->getMessage() }}</div>
                    </td>
                </tr>
                @endif

                @if ($error->getLocation())
                <tr>
                    <td style="padding:4px 28px 12px; font-size:14px;">
                        <strong>File:</strong>
                        <code style="font-family:Consolas, Menlo, monospace; font-size:13px; word-break:break-all;">{{ $error->getLocation() }}</code>
                    </td>
                </tr>
                @endif

                @if (count($error->getDetails()))
                <tr>
                    <td style="padding:8px 28px 12px;">
                        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse; font-size:14px;">
                            @foreach ($error->getDetails() as $label => $value)
                            <tr>
                                <td style="padding:7px 12px 7px 0; border-bottom:1px solid #f3f4f6; color:#6b7280; white-space:nowrap; vertical-align:top; width:1%;">{{ $label }}</td>
                                <td style="padding:7px 0; border-bottom:1px solid #f3f4f6; word-break:break-word;">{{ $value }}</td>
                            </tr>
                            @endforeach
                        </table>
                    </td>
                </tr>
                @endif

                @if (count($error->getPrevious()))
                <tr>
                    <td style="padding:8px 28px 12px; font-size:14px;">
                        <strong>Caused by</strong>
                        @foreach ($error->getPrevious() as $previous)
                        <div style="margin-top:6px; word-break:break-word;">
                            <code style="font-family:Consolas, Menlo, monospace; font-size:13px;">{{ $previous['class'] }}</code>: {{ $previous['message'] }}
                            <div style="color:#6b7280; font-size:12px;">{{ $previous['location'] }}</div>
                        </div>
                        @endforeach
                    </td>
                </tr>
                @endif

                @if ($error->getTrace())
                <tr>
                    <td style="padding:8px 28px 24px;">
                        <strong style="font-size:14px;">Stack trace</strong>
                        <pre style="margin:8px 0 0; background:#111827; color:#e5e7eb; padding:14px; border-radius:6px; font-family:Consolas, Menlo, monospace; font-size:12px; line-height:1.5; white-space:pre-wrap; word-break:break-all;">{{ $error->getTrace() }}</pre>
                    </td>
                </tr>
                @endif

                <tr>
                    <td style="padding:14px 28px; background:#f9fafb; color:#9ca3af; font-size:12px;">
                        Sent by Laravel Error Reporter &middot; {{ $error->getOccurredAt() }}
                    </td>
                </tr>
            </table>
        </td>
    </tr>
</table>
</body>
</html>
