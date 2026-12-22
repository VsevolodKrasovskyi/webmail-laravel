// Text of the API documentation shown on the "API access" page. Keep it in step with app/Http/Controllers/Api/*.
// base: address of the API, for example https://mail.example.com/api/v1

export function buildZones(base) {
    const curl = (method, path, body) => {
        const lines = [`curl -X ${method} ${base}${path} \\`, '  -H "Authorization: Bearer $TOKEN" \\', '  -H "Accept: application/json"'];
        if (body) {
            lines[lines.length - 1] += ' \\';
            lines.push('  -H "Content-Type: application/json" \\', `  -d '${JSON.stringify(body)}'`);
        }
        return lines.join('\n');
    };

    return [
        {
            id: 'domains',
            title: 'Domains',
            intro: 'Zone domains. A new domain gets a DKIM key pair. The API does not publish DNS records: set them by hand or use "Sync DNS" on the Domains page.',
            endpoints: [
                ['GET', '/domains', 'List. Filter: ?name=example.com'],
                ['POST', '/domains', 'Create'],
                ['GET', '/domains/{id}', 'One domain with its DKIM public key'],
                ['PATCH', '/domains/{id}', 'Switch on or off'],
                ['DELETE', '/domains/{id}', 'Delete. 409 while the domain has mailboxes or aliases'],
            ],
            fields: [
                { title: 'POST /domains', items: [['name', 'string', true, 'Domain name, for example example.com. Saved in lowercase']] },
                { title: 'PATCH /domains/{id}', items: [['is_active', 'boolean', true, 'false stops mail for the domain and blocks new mailboxes on it']] },
            ],
            examples: [
                {
                    title: 'Create a domain',
                    code: curl('POST', '/domains', { name: 'example.com' }),
                    response: `{
  "data": {
    "id": 1,
    "name": "example.com",
    "is_active": true,
    "dkim_selector": "mail",
    "dkim_public_key": "MIIBIjANBgkqh...",
    "mailboxes_count": 0,
    "aliases_count": 0,
    "created_at": "2026-12-22T12:00:00+00:00"
  }
}`,
                },
            ],
        },
        {
            id: 'mailboxes',
            title: 'Mailboxes',
            intro: 'Zone mailboxes. The domain of the address must exist and be active. The address cannot be changed after creation, delete the mailbox and make a new one instead.',
            endpoints: [
                ['GET', '/mailboxes', 'List. Filters: ?domain=example.com, ?email=info@example.com'],
                ['POST', '/mailboxes', 'Create'],
                ['GET', '/mailboxes/{id}', 'One mailbox'],
                ['PATCH', '/mailboxes/{id}', 'Change password, name, quota or switch on or off'],
                ['DELETE', '/mailboxes/{id}', 'Delete'],
            ],
            fields: [
                {
                    title: 'POST /mailboxes',
                    items: [
                        ['email', 'string', true, 'Full address. Letters, digits and . _ + - before the @. Saved in lowercase'],
                        ['password', 'string', true, 'At least 8 characters. Stored as a hash, never returned'],
                        ['name', 'string', false, 'Display name'],
                        ['quota_mb', 'integer', false, 'Quota in MB. The server default is used when it is not sent'],
                    ],
                },
                {
                    title: 'PATCH /mailboxes/{id} (send only what changes)',
                    items: [
                        ['password', 'string', false, 'At least 8 characters'],
                        ['name', 'string|null', false, 'Display name'],
                        ['quota_mb', 'integer', false, 'Quota in MB'],
                        ['is_active', 'boolean', false, 'false blocks the mailbox'],
                    ],
                },
            ],
            examples: [
                {
                    title: 'Create a mailbox',
                    code: curl('POST', '/mailboxes', { email: 'info@example.com', password: 'long-enough-1', name: 'Info', quota_mb: 1024 }),
                    response: `{
  "data": {
    "id": 5,
    "email": "info@example.com",
    "name": "Info",
    "domain": "example.com",
    "quota_mb": 1024,
    "is_active": true,
    "created_at": "2026-12-22T12:05:00+00:00"
  }
}`,
                },
                {
                    title: 'Change the password',
                    code: curl('PATCH', '/mailboxes/5', { password: 'new-long-password' }),
                    response: null,
                },
            ],
        },
        {
            id: 'users',
            title: 'Users',
            intro: 'Zone users. Panel users who see only the mailboxes attached to them. A user made through the API is never an administrator and manages no whole domain. Administrators cannot be changed or deleted through the API (403).',
            endpoints: [
                ['GET', '/users', 'List with their mailboxes. Filter: ?email=ann@client.test'],
                ['POST', '/users', 'Create, optionally with mailboxes'],
                ['GET', '/users/{id}', 'One user'],
                ['PATCH', '/users/{id}', 'Change name or password'],
                ['DELETE', '/users/{id}', 'Delete'],
                ['POST', '/users/{id}/mailboxes', 'Attach one more mailbox (repeating the call changes nothing)'],
                ['DELETE', '/users/{id}/mailboxes/{mailbox_id}', 'Detach a mailbox'],
            ],
            fields: [
                {
                    title: 'POST /users',
                    items: [
                        ['name', 'string', true, 'Name'],
                        ['email', 'string', true, 'Sign-in address of the panel, unique. Saved in lowercase'],
                        ['password', 'string', true, 'At least 10 characters'],
                        ['mailbox_ids', 'integer[]', false, 'Mailboxes the user gets access to'],
                        ['verified', 'boolean', false, 'true marks the address as confirmed. By default the user confirms it by e-mail before the first sign-in'],
                    ],
                },
                {
                    title: 'PATCH /users/{id}',
                    items: [
                        ['name', 'string', false, 'Name'],
                        ['password', 'string', false, 'At least 10 characters'],
                    ],
                },
                { title: 'POST /users/{id}/mailboxes', items: [['mailbox_id', 'integer', true, 'Id of an existing mailbox']] },
            ],
            examples: [
                {
                    title: 'Create a user bound to a mailbox',
                    code: curl('POST', '/users', { name: 'Ann', email: 'ann@client.test', password: 'long-enough-password', mailbox_ids: [5], verified: true }),
                    response: `{
  "data": {
    "id": 12,
    "name": "Ann",
    "email": "ann@client.test",
    "verified": true,
    "is_admin": false,
    "mailboxes": [{ "id": 5, "email": "info@example.com" }],
    "created_at": "2026-12-22T12:10:00+00:00"
  }
}`,
                },
                {
                    title: 'Attach another mailbox',
                    code: curl('POST', '/users/12/mailboxes', { mailbox_id: 6 }),
                    response: null,
                },
            ],
        },
    ];
}

export const errors = [
    ['401', 'No token, or the token is unknown or revoked'],
    ['403', 'The token has no access to this zone, or the user is an administrator'],
    ['404', 'No such domain, mailbox or user'],
    ['409', 'A domain that still has mailboxes or aliases cannot be deleted'],
    ['422', 'Validation failed. The body has "message" and "errors" with the fields'],
    ['429', 'Too many requests: the limit is 120 per minute'],
];
