-- Add or update the primary administrator credentials.
-- Username: Admin
-- Password: Admin123

INSERT INTO `admin_user_account`
    (`name`, `username`, `password`, `access_level`, `is_active`, `must_change_credentials`, `last_login`)
VALUES
    ('ASA SUP', 'Admin', '$6$rounds=100000$EbVW59DxivCFu67n$fUxahZH2jcrr1QWAXDOy6k6P0egiirDhE.nbvvZDcxMYO/kXEILQcfPXaV4B0Wzs3ZBJIrSjmrKT.hSDNxArc/', 'ADMIN', 1, 0, NULL)
ON DUPLICATE KEY UPDATE
    `name` = VALUES(`name`),
    `password` = VALUES(`password`),
    `access_level` = VALUES(`access_level`),
    `is_active` = VALUES(`is_active`),
    `must_change_credentials` = VALUES(`must_change_credentials`);
