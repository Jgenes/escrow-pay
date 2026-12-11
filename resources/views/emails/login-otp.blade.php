<!DOCTYPE html>
<html lang="en">
    <body style="margin: 0; background: #f5f6fa; color: #171a28; font-family: Arial, Helvetica, sans-serif;">
        <div style="max-width: 520px; margin: 36px auto; padding: 32px; border: 1px solid #e8eaf0; border-radius: 18px; background: #ffffff;">
            <p style="margin: 0 0 24px; color: #4a6cf7; font-size: 18px; font-weight: 700;">Airlipa</p>
            <h1 style="margin: 0 0 12px; font-size: 24px;">Your sign-in code</h1>
            <p style="margin: 0 0 24px; color: #686d7d; line-height: 1.6;">Enter this one-time code to finish signing in. It expires in {{ $expiresInMinutes }} minutes.</p>
            <p style="margin: 0 0 24px; padding: 18px; border-radius: 12px; background: #f1f3ff; color: #273fbb; font-size: 32px; font-weight: 700; letter-spacing: 8px; text-align: center;">{{ $code }}</p>
            <p style="margin: 0; color: #686d7d; font-size: 13px; line-height: 1.6;">If you did not request this code, you can safely ignore this email.</p>
        </div>
    </body>
</html>
