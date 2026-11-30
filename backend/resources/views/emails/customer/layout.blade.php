<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $subject ?? 'BMANNY Notification' }}</title>
    <style>
        body {
            margin: 0;
            padding: 0;
            background-color: #F1F5F9;
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif;
            color: #0F172A;
            -webkit-font-smoothing: antialiased;
        }
        table {
            border-collapse: collapse;
        }
        .container {
            width: 100%;
            max-width: 600px;
            margin: 0 auto;
            background-color: #FFFFFF;
        }
        .header {
            background-color: #0F172A;
            padding: 32px 36px 28px;
            text-align: left;
            border-bottom: 3px solid #F59E0B;
        }
        .brand-name {
            font-size: 22px;
            font-weight: 800;
            letter-spacing: 1.5px;
            color: #FFFFFF;
            text-transform: uppercase;
            margin: 0;
            display: inline-block;
        }
        .brand-sub {
            font-size: 11px;
            font-weight: 600;
            letter-spacing: 1px;
            color: #94A3B8;
            text-transform: uppercase;
            margin-top: 4px;
        }
        .body-content {
            padding: 36px 36px 28px;
        }
        .greeting {
            font-size: 18px;
            font-weight: 700;
            color: #0F172A;
            margin: 0 0 12px;
        }
        .intro-text {
            font-size: 14px;
            line-height: 1.6;
            color: #475569;
            margin: 0 0 24px;
        }
        .badge {
            display: inline-block;
            padding: 4px 12px;
            font-size: 11px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            border-radius: 9999px;
        }
        .badge-blue { background-color: #EFF6FF; color: #1D4ED8; border: 1px solid #BFDBFE; }
        .badge-amber { background-color: #FFFBEB; color: #B45309; border: 1px solid #FDE68A; }
        .badge-green { background-color: #ECFDF5; color: #047857; border: 1px solid #A7F3D0; }
        .badge-purple { background-color: #FAF5FF; color: #7E22CE; border: 1px solid #E9D5FF; }
        .badge-red { background-color: #FEF2F2; color: #B91C1C; border: 1px solid #FECACA; }
        
        .card-box {
            background-color: #F8FAFC;
            border: 1px solid #E2E8F0;
            border-radius: 10px;
            padding: 20px;
            margin: 20px 0 24px;
        }
        .card-title {
            font-size: 12px;
            font-weight: 700;
            color: #64748B;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            margin: 0 0 12px;
            border-bottom: 1px solid #E2E8F0;
            padding-bottom: 8px;
        }
        .detail-row {
            display: table;
            width: 100%;
            margin-bottom: 8px;
        }
        .detail-label {
            display: table-cell;
            width: 40%;
            font-size: 13px;
            font-weight: 600;
            color: #64748B;
            padding: 4px 0;
        }
        .detail-value {
            display: table-cell;
            width: 60%;
            font-size: 13px;
            font-weight: 600;
            color: #0F172A;
            padding: 4px 0;
            text-align: right;
        }
        .highlight-box {
            background-color: #EFF6FF;
            border-left: 4px solid #3B82F6;
            padding: 14px 18px;
            border-radius: 0 8px 8px 0;
            margin: 20px 0;
            font-size: 13px;
            line-height: 1.5;
            color: #1E40AF;
        }
        .warning-box {
            background-color: #FEF2F2;
            border-left: 4px solid #EF4444;
            padding: 14px 18px;
            border-radius: 0 8px 8px 0;
            margin: 20px 0;
            font-size: 13px;
            line-height: 1.5;
            color: #991B1B;
        }
        .footer {
            background-color: #F8FAFC;
            border-top: 1px solid #E2E8F0;
            padding: 28px 36px;
            font-size: 12px;
            line-height: 1.6;
            color: #64748B;
        }
        .footer-heading {
            font-weight: 700;
            color: #334155;
            margin: 0 0 6px;
            text-transform: uppercase;
            font-size: 11px;
            letter-spacing: 0.5px;
        }
        .divider {
            height: 1px;
            background-color: #E2E8F0;
            margin: 20px 0;
        }
    </style>
</head>
<body>
    <table width="100%" cellpadding="0" cellspacing="0" role="presentation" style="background-color: #F1F5F9; padding: 24px 12px;">
        <tr>
            <td align="center">
                <table class="container" cellpadding="0" cellspacing="0" role="presentation" style="border-radius: 12px; overflow: hidden; box-shadow: 0 4px 16px rgba(15, 23, 42, 0.08);">
                    <!-- Brand Header -->
                    <tr>
                        <td class="header">
                            <table width="100%" cellpadding="0" cellspacing="0">
                                <tr>
                                    <td>
                                        <div class="brand-name">BMANNY</div>
                                        <div class="brand-sub">OEM Manufacturing & Custom Rebranding</div>
                                    </td>
                                    <td align="right" valign="middle">
                                        @yield('header_badge')
                                    </td>
                                </tr>
                            </table>
                        </td>
                    </tr>

                    <!-- Main Body -->
                    <tr>
                        <td class="body-content">
                            @yield('content')
                        </td>
                    </tr>

                    <!-- Company Footer -->
                    <tr>
                        <td class="footer">
                            <div class="footer-heading">BMANNY Partners Inc.</div>
                            <div>Bolonsiri Main Rd, corner Tambis St, Camaman-an, Cagayan De Oro City, 9000 Misamis Oriental &bull; High-Capacity OEM Powder Blending & Packaging</div>
                            <div style="margin-top: 6px;">
                                <strong>Operating Hours:</strong> Monday &ndash; Friday, 9:00 AM &ndash; 5:00 PM PHT<br>
                                <strong>Support:</strong> <a href="mailto:support@bmanny.com" style="color: #3B82F6; text-decoration: none;">support@bmanny.com</a> &bull; (+63) 912 345 6789
                            </div>
                            <div class="divider"></div>
                            <div style="font-size: 11px; color: #94A3B8;">
                                This is an automated notification regarding your customer account at BMANNY. Please do not reply directly to this email. For inquiries or adjustments, contact your designated Sales Agent or support team.
                            </div>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
