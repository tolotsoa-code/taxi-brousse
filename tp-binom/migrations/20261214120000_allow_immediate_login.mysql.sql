UPDATE `users`
SET `email_verified_at` = COALESCE(`email_verified_at`, CURRENT_TIMESTAMP),
    `pending_email` = CASE
        WHEN `pending_email` = `email` THEN NULL
        ELSE `pending_email`
    END
WHERE `email_verified_at` IS NULL;
