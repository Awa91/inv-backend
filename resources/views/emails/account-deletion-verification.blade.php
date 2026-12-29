<!doctype html>
<html lang="en">
<body style="font-family: system-ui, -apple-system, sans-serif; color: #0f172a; line-height: 1.5;">
  <h2>Confirm Account Deletion</h2>
  <p>
    We received a request (Reference #{{ $requestId }}) to permanently delete this account.
    This link expires in {{ $expiresInMinutes }} minutes.
  </p>
  <p>
    <a href="{{ $verifyUrl }}" style="display:inline-block;padding:10px 16px;background:#b91c1c;color:#fff;text-decoration:none;border-radius:6px;">
      Confirm Permanent Deletion
    </a>
  </p>
  <p>When confirmed:</p>
  <ul>
    <li>All Sanctum API tokens and active sessions are revoked.</li>
    <li>Your profile record and uploaded files under <code>settings/{user_id}/</code> are deleted.</li>
    <li>Invoice branding and bank PII snapshots are scrubbed.</li>
    <li>Anonymized invoice totals remain archived for statutory tax and audit compliance.</li>
  </ul>
  <p style="color:#475569;font-size:0.9rem;">
    If you did not request this, ignore this email—no data will be modified.
  </p>
</body>
</html>
