<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>503 - Under Maintenance | FreitX</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body { font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif; background: #0f172a; color: #f8fafc; min-height: 100vh; display: flex; align-items: center; justify-content: center; padding: 20px; }
        .card { background: #1e293b; border: 1px solid #334155; border-radius: 12px; padding: 48px 40px; max-width: 520px; width: 100%; text-align: center; box-shadow: 0 20px 40px rgba(0,0,0,0.4); }
        .badge { display: inline-block; background: rgba(59,130,246,0.15); color: #3b82f6; font-weight: 700; font-size: 14px; padding: 6px 14px; border-radius: 999px; margin-bottom: 20px; letter-spacing: 0.5px; }
        h1 { font-size: 32px; font-weight: 700; margin-bottom: 12px; color: #ffffff; }
        p { color: #94a3b8; font-size: 15px; line-height: 1.6; margin-bottom: 32px; }
        .btn { display: inline-flex; align-items: center; justify-content: center; gap: 8px; background: #2563eb; color: #ffffff; text-decoration: none; font-weight: 600; font-size: 14px; padding: 12px 24px; border-radius: 8px; transition: background 0.2s ease; cursor: pointer; border: none; }
        .btn:hover { background: #1d4ed8; }
        .footer { margin-top: 32px; font-size: 12px; color: #64748b; }
    </style>
</head>
<body>
    <div class="card">
        <div class="badge">HTTP 503</div>
        <h1>System Under Maintenance</h1>
        <p>FreitX is currently undergoing scheduled maintenance or updates. Services will resume shortly.</p>
        <div>
            <button onclick="window.location.reload()" class="btn">Check Again</button>
        </div>
        <div class="footer">FreitX Freight Management Platform</div>
    </div>
</body>
</html>
