<?php

use LaraSlice\Slices\Notifications\Jobs\FlushNotificationDigest;
use LaraSlice\Slices\Webhooks\Jobs\DeliverWebhookDelivery;

return [
    /*
    |--------------------------------------------------------------------------
    | Slices Directory
    |--------------------------------------------------------------------------
    |
    | Path where modular vertical slices reside in your application.
    | Default is `app/Slices`. Each slice is an independent module.
    |
    */
    'slices_path' => app_path('Slices'),

    /*
    |--------------------------------------------------------------------------
    | Rendering Kit
    |--------------------------------------------------------------------------
    |
    | The kit renders this application's surfaces: null is the
    | house kit (the standard Soul); 'replica' renders a ported
    | application in its source's own identity (100%-clone
    | ports). The Mind's `design.kit` overrides this per system;
    | `?kit=` overrides per request (developer escape hatch).
    */
    'kit' => env('LARASLICE_KIT'),

    /*
    |--------------------------------------------------------------------------
    | Theme Dark-Mode Policy (ThemeRuntime contract)
    |--------------------------------------------------------------------------
    | 'class'  light until the user explicitly toggles (default).
    | 'system' follow prefers-color-scheme when no choice stored.
    | false    light-only; dark disabled pre-paint and in the store.
    | The pre-paint restorer reads this; registerBlatUI's darkMode
    | option must match it.
    */
    'theme_dark_mode' => env('LARASLICE_THEME_DARK_MODE', 'class'),

    /*
    |--------------------------------------------------------------------------
    | Audit & Compliance Trail
    |--------------------------------------------------------------------------
    */
    'audit' => [
        // false stops writing audit records
        'enabled' => (bool) env('LARASLICE_AUDIT_ENABLED', true),
        // Retention is DECLARED policy (audit spec R5): null = not
        // declared, and pruning under an undeclared retention is
        // rejected. Set LARASLICE_AUDIT_RETENTION_DAYS to declare.
        'retention_days' => env('LARASLICE_AUDIT_RETENTION_DAYS') !== null ? (int) env('LARASLICE_AUDIT_RETENTION_DAYS') : null,
        // true schedules `laraslice:audit:prune --force` daily (requires the Laravel scheduler)
        'auto_prune' => (bool) env('LARASLICE_AUDIT_AUTO_PRUNE', false),
        // true: AuditChain::verify() FAILS when the audit table/chain
        // column is absent (dropped table != clean trail). Installed
        // production hosts should set this; pre-install stays ok.
        'require_chain' => (bool) env('LARASLICE_AUDIT_REQUIRE_CHAIN', false),
        // External anchor signing key (base64 sodium secret key/seed),
        // kept OUTSIDE the DB; see Core\Audit\AuditAnchor. Null = anchors
        // are signed by an external tool, verified with the public key.
        'anchor_key' => env('LARASLICE_AUDIT_ANCHOR_KEY'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Rate Limits (per minute)
    |--------------------------------------------------------------------------
    | Named limiters registered by the service provider:
    | laraslice-login / laraslice-register / laraslice-mfa /
    | laraslice-ai / laraslice-api. Hosts attach them with
    | `throttle:laraslice-login` etc. on their own routes (a custom
    | portal login that bypasses the core auth routes MUST attach
    | laraslice-login itself) and `throttle:laraslice-api` on the
    | api middleware group. Values are read per request, so a host
    | config change takes effect without re-registering limiters.
    | A stale published config without this section behaves exactly
    | like the defaults below.
    */
    'rate_limits' => [
        'login_per_minute' => (int) env('LARASLICE_RATE_LOGIN_PER_MINUTE', 5),
        'login_ip_per_minute' => (int) env('LARASLICE_RATE_LOGIN_IP_PER_MINUTE', 20),
        'register_per_minute' => (int) env('LARASLICE_RATE_REGISTER_PER_MINUTE', 3),
        'mfa_per_minute' => (int) env('LARASLICE_RATE_MFA_PER_MINUTE', 5),
        'mfa_ip_per_minute' => (int) env('LARASLICE_RATE_MFA_IP_PER_MINUTE', 20),
        'ai_per_minute' => (int) env('LARASLICE_RATE_AI_PER_MINUTE', 30),
        // Generic authenticated API ceiling, keyed by user id
        // (falling back to IP for anonymous calls).
        'api_per_minute' => (int) env('LARASLICE_RATE_API_PER_MINUTE', 60),
    ],

    /*
    |--------------------------------------------------------------------------
    | Scheduled Effects (declared in slice Hearts)
    |--------------------------------------------------------------------------
    */
    'effects' => [
        // true schedules `slice:run-effects` daily (requires the Laravel scheduler);
        // the command also runs on demand. Effects are declared per slice under
        // the Heart's top-level `effects` key — settings sweeps and recomputes.
        'schedule' => (bool) env('LARASLICE_EFFECTS_SCHEDULE', true),
    ],

    /*
    |--------------------------------------------------------------------------
    | Slices Namespace
    |--------------------------------------------------------------------------
    */
    'slices_namespace' => 'App\\Slices',

    /*
    |--------------------------------------------------------------------------
    | Flutter Project Export Path
    |--------------------------------------------------------------------------
    |
    | Directory where matching Flutter slices, models, and HTTP clients
    | will be scaffolded when running `php artisan slice:export-flutter`.
    |
    */
    'flutter_path' => base_path('flutter_app'),

    /*
    |--------------------------------------------------------------------------
    | Auto Discovery
    |--------------------------------------------------------------------------
    |
    | Automatically register routes, migrations, views, and commands
    | from all slices containing a `slice.json` manifest.
    |
    */
    'auto_discovery' => true,

    /*
    | Middleware applied to routes in newly generated slices. Admin CRUD
    | endpoints require authentication by default; public access is explicit.
    */
    'generated_routes' => [
        'web_middleware' => ['web', 'auth'],
        'api_middleware' => ['api', 'auth:sanctum'],
    ],

    /*
    | Listing pages use the BlatUI data-table, which searches, sorts and pages
    | in the browser. Index pages load up to this many rows; a notice appears
    | when a table holds more.
    */
    'data_table' => [
        'max_rows' => (int) env('LARASLICE_DATA_TABLE_MAX_ROWS', 1000),
    ],

    'forms' => [
        // Maximum rows loaded into a relationship <select>; the selected value is always included
        'relationship_options_limit' => (int) env('LARASLICE_RELATIONSHIP_OPTIONS_LIMIT', 500),
    ],

    /*
    |--------------------------------------------------------------------------
    | Record Attachment Uploads (audit V2/B2)
    |--------------------------------------------------------------------------
    |
    | Attachments uploaded on record pages are stored on a NON-public disk
    | and served only through the authorised download route. Only the
    | allowlisted extensions are accepted; the sniffed MIME type must agree
    | with the extension. Never add executable types (php, exe, sh, js…)
    | to this list.
    */
    'uploads' => [
        'disk' => env('LARASLICE_UPLOADS_DISK', 'local'),
        'allowed_extensions' => ['pdf', 'png', 'jpg', 'jpeg', 'gif', 'webp', 'txt', 'csv', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'zip'],
        'max_kilobytes' => (int) env('LARASLICE_UPLOADS_MAX_KB', 10240),
    ],

    /*
    |--------------------------------------------------------------------------
    | Authentication
    |--------------------------------------------------------------------------
    |
    | Self-service sign-up through POST /api/auth/register is off unless
    | LARASLICE_API_REGISTRATION=true.
    |
    */
    /*
    |--------------------------------------------------------------------------
    | Navigation — installed slices (SliceContract §7.20, experimental)
    |--------------------------------------------------------------------------
    | Marketplace/registry/zip-installed slices (declaration marker:
    | `installed: true` or `source: marketplace|registry|zip`) contribute
    | their sidebar entry to one "Installed Slices" group, capability-
    | gated by navigation.permission/roles like every slice. A slice
    | declaring its own navigation group keeps it. Set
    | LARASLICE_NAV_INSTALLED_GROUP=false to file installed slices by
    | domain group instead.
    */
    'nav' => [
        'installed_group' => (bool) env('LARASLICE_NAV_INSTALLED_GROUP', true),
        'installed_group_label' => env('LARASLICE_NAV_INSTALLED_GROUP_LABEL', 'Installed Slices'),
        // Mobile bottom navigation derived from the same grouped
        // structure as the sidebar (NavStructure::mobileNav):
        // primary destinations + a More sheet with the rest,
        // installed slices included. Set
        // LARASLICE_NAV_MOBILE_BOTTOM_NAV=false to keep only the
        // sidebar drawer on mobile.
        'mobile_bottom_nav' => (bool) env('LARASLICE_NAV_MOBILE_BOTTOM_NAV', true),
    ],

    /*
    |--------------------------------------------------------------------------
    | Phase A Slice Package Lifecycle & Nav Surface
    |--------------------------------------------------------------------------
    */
    'lifecycle' => [
        'enabled' => (bool) env('LARASLICE_LIFECYCLE_ENABLED', true),
        'routes_enabled' => (bool) env('LARASLICE_LIFECYCLE_ROUTES_ENABLED', true),
        'route_prefix' => env('LARASLICE_LIFECYCLE_ROUTE_PREFIX', 'installed-slices'),
        'layout' => env('LARASLICE_LIFECYCLE_LAYOUT', 'layouts.app'),
        'lock_path' => env('LARASLICE_LIFECYCLE_LOCK_PATH'),
        'slices_path' => env('LARASLICE_LIFECYCLE_SLICES_PATH'),
        'ledger_path' => env('LARASLICE_LIFECYCLE_LEDGER_PATH'),
    ],

    'auth' => [
        // Local/dev only: set LARASLICE_MFA_ENABLED=false to skip MFA enroll/challenge after password.
        // Default true — never disable in production.
        'mfa_enabled' => (bool) env('LARASLICE_MFA_ENABLED', true),
        'api_registration' => (bool) env('LARASLICE_API_REGISTRATION', false),
        // Lifetime of the email-verification code issued at API registration (audit V7/B10).
        'email_verification_ttl_minutes' => (int) env('LARASLICE_EMAIL_VERIFICATION_TTL_MINUTES', 60),
        // Passkeys (WebAuthn) on by default; LARASLICE_PASSKEYS_ENABLED=false hides
        // the login button and 404s every passkey endpoint (password + TOTP remain).
        'passkeys_enabled' => (bool) env('LARASLICE_PASSKEYS_ENABLED', true),
        // Where a successful passkey sign-in lands when no intended URL is stored.
        // Projects with their own portal home set this (e.g. '/overview').
        'home_url' => env('LARASLICE_AUTH_HOME_URL'),
        'passkey_user_verification' => env('LARASLICE_PASSKEY_USER_VERIFICATION', 'preferred'),
        'passkey_require_user_verification' => (bool) env('LARASLICE_PASSKEY_REQUIRE_UV', false),
        'passkey_enforce_signature_counter' => (bool) env('LARASLICE_PASSKEY_ENFORCE_SIGNATURE_COUNTER', false),
        // Crypto-agility (SliceContract §7.17 experimental profile, owner
        // rule 11 Dec 2026): algorithms are DECLARED here / in host config,
        // never hard-coded in application code, so migration (incl. NIST
        // post-quantum) is a config change with evidence, not a rewrite.
        // Password hashing driver: host `hashing.driver` (argon2id/bcrypt);
        // symmetric cipher: host `app.cipher`. This block declares the rest.
        'crypto' => [
            // Integrity hash for audit chain etc. Changing it starts a new
            // chain epoch: old entries verify under the old algorithm only
            // inside a recorded migration window (no silent downgrade).
            'integrity_hash' => env('LARASLICE_CRYPTO_INTEGRITY_HASH', 'sha256'),
            // Declared NIST PQC successor per data class, e.g.
            // ['personal' => 'ML-KEM-768 hybrid TLS', 'safeguarding' => '...'].
            // Empty = undeclared = a finding CryptoAgility::findings() reports.
            'pqc_successors' => [],
            // Data classes whose confidentiality must outlive the current
            // suite (harvest-now-decrypt-later), e.g. ['safeguarding','pii'].
            'harvest_sensitive_classes' => [],
            // Declared key-rotation interval (days); null = undeclared finding.
            'key_rotation_days' => env('LARASLICE_CRYPTO_KEY_ROTATION_DAYS') !== null ? (int) env('LARASLICE_CRYPTO_KEY_ROTATION_DAYS') : null,
            // Hosting criterion: endpoint offers PQC-ready (hybrid) TLS?
            // null = unchecked, false = named blocker, true = verified.
            'tls_pqc_ready' => env('LARASLICE_CRYPTO_TLS_PQC_READY') !== null ? (bool) env('LARASLICE_CRYPTO_TLS_PQC_READY') : null,
        ],
        // API token hygiene (audit V4/B4): issued Sanctum tokens carry these
        // scoped abilities by default — never the wildcard — and expire.
        // A wildcard token can only be minted when explicitly requested by
        // a platform (super-admin / super-dev) account.
        'api_token_abilities' => ['api.access'],
        'api_token_expiry_minutes' => (int) env('LARASLICE_API_TOKEN_EXPIRY_MINUTES', 43200),
        // Self-service security actions (disable TOTP, regenerate recovery
        // codes, issue device code, enrol/revoke passkey, change email)
        // require step-up re-auth: fresh step-up marker, current_password,
        // or a TOTP code. Session alone is not enough (P0 Left).
        'self_service_step_up' => (bool) env('LARASLICE_SELF_SERVICE_STEP_UP', true),
        'oidc' => [
            'enabled' => (bool) env('LARASLICE_OIDC_ENABLED', false),
            'auto_provision' => (bool) env('LARASLICE_OIDC_AUTO_PROVISION', true),
            'default_role' => env('LARASLICE_OIDC_DEFAULT_ROLE', 'viewer'),
            'providers' => [],
        ],
        // Social sign-in (OIDC providers, e.g. Google). Off by default;
        // projects opt in per provider. Identity hardening (§7.19):
        // unverified email never stored, linked login honours 2FA,
        // provider failure returns to sign-in (never bare 500).
        'social' => [
            'enabled' => (bool) env('LARASLICE_SOCIAL_ENABLED', false),
            'providers' => [
                'google' => [
                    'enabled' => (bool) env('LARASLICE_SOCIAL_GOOGLE_ENABLED', false),
                    'issuer' => 'https://accounts.google.com',
                    'authorization_endpoint' => 'https://accounts.google.com/o/oauth2/v2/auth',
                    'token_endpoint' => 'https://oauth2.googleapis.com/token',
                    'jwks_uri' => 'https://www.googleapis.com/oauth2/v3/certs',
                    'client_id' => env('GOOGLE_CLIENT_ID'),
                    'client_secret' => env('GOOGLE_CLIENT_SECRET'),
                    'scopes' => 'openid profile email',
                ],
            ],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Security Response Headers (audit B14)
    |--------------------------------------------------------------------------
    |
    | The SecurityHeaders middleware is pushed onto the `web` middleware
    | group by default and sets HSTS (HTTPS only), X-Content-Type-Options,
    | X-Frame-Options, Referrer-Policy and a Content-Security-Policy, and
    | strips X-Powered-By from responses. All keys are read with code
    | defaults, so a stale published config without this section behaves
    | exactly like the defaults below.
    |
    | CSP mode: the BlatUI/Alpine UI evaluates inline expressions and
    | uses inline styles, so the policy ships as `report-only` — it is
    | sent (and violations are visible/reportable) without breaking the
    | UI. Set LARASLICE_CSP_MODE=enforce to send it as an enforcing
    | Content-Security-Policy once your app has cleared its violations,
    | or `off` to send no CSP header. The default policy's script/style
    | allowances ('unsafe-inline', plus 'unsafe-eval' for Alpine's
    | expression compiler) are the minimum the stack needs today.
    */
    'security' => [
        'enabled' => (bool) env('LARASLICE_SECURITY_HEADERS_ENABLED', true),
        'remove_powered_by' => true,
        'hsts' => [
            'enabled' => true,
            'max_age' => (int) env('LARASLICE_HSTS_MAX_AGE', 31536000),
            'include_subdomains' => true,
            'preload' => false,
        ],
        'content_type_options' => 'nosniff',
        'frame_options' => 'SAMEORIGIN',
        'referrer_policy' => 'strict-origin-when-cross-origin',
        'csp' => [
            'mode' => env('LARASLICE_CSP_MODE', 'report-only'),
            'report_uri' => env('LARASLICE_CSP_REPORT_URI'),
            // A full policy string here overrides `directives` below.
            'policy' => env('LARASLICE_CSP_POLICY'),
            'directives' => [
                'default-src' => ["'self'"],
                'base-uri' => ["'self'"],
                'form-action' => ["'self'"],
                'frame-ancestors' => ["'self'"],
                'object-src' => ["'none'"],
                'img-src' => ["'self'", 'data:', 'blob:'],
                'media-src' => ["'self'", 'data:', 'blob:'],
                'font-src' => ["'self'", 'data:'],
                'style-src' => ["'self'", "'unsafe-inline'"],
                'script-src' => ["'self'", "'unsafe-inline'", "'unsafe-eval'"],
                'connect-src' => ["'self'"],
                'worker-src' => ["'self'", 'blob:'],
                'manifest-src' => ["'self'"],
            ],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Web Wizard & Slice Studio
    |--------------------------------------------------------------------------
    |
    | The studio writes PHP files and runs migrations, so it is disabled unless
    | LARASLICE_WIZARD_ENABLED=true. Even when enabled, file writes, migrations
    | and destructive actions are refused in production unless
    | LARASLICE_WIZARD_ALLOW_IN_PRODUCTION=true.
    |
    */
    'wizard' => [
        'enabled' => (bool) env('LARASLICE_WIZARD_ENABLED', false),
        'allow_in_production' => (bool) env('LARASLICE_WIZARD_ALLOW_IN_PRODUCTION', false),
        'middleware' => ['web', 'auth'],
        // Phase 0 (Decision 14): Studio routes register ONLY in
        // these environments — an allowlist, not the old implicit
        // "anything except production" posture. Override per host.
        'allowed_environments' => array_values(array_filter(array_map('trim', explode(',', (string) env('LARASLICE_WIZARD_ALLOWED_ENVIRONMENTS', 'local,development,testing'))))),
    ],

    /*
    |--------------------------------------------------------------------------
    | Dev Studio — security posture (Phase 0)
    |--------------------------------------------------------------------------
    |
    | enforced:         when true, the literal `studio.*` wildcard
    |                   permission no longer satisfies Studio gates
    |                   (named permissions or the platform personas
    |                   still do — Decision 16 separation of duties).
    | production_hosts: DB hosts that ARE production. If the default
    |                   connection points at one of them, Studio
    |                   refuses to boot (routes never register).
    | frozen:           project freeze (Decision 13/16 kill-switch
    |                   tier 2) — every Studio write surface refuses
    |                   while frozen. A `FROZEN` file in
    |                   storage/app/laraslice/ has the same effect
    |                   and can be dropped without touching config.
    |
    */
    'studio' => [
        'enforced' => (bool) env('LARASLICE_STUDIO_ENFORCED', false),
        'team_mode' => (bool) env('LARASLICE_STUDIO_TEAM_MODE', false),
        'production_hosts' => array_values(array_filter(array_map('trim', explode(',', (string) env('LARASLICE_STUDIO_PRODUCTION_HOSTS', ''))))),
        'frozen' => (bool) env('LARASLICE_STUDIO_FROZEN', false),
        'ci_status_path' => env('LARASLICE_CI_STATUS_PATH'),
        'compare_env_path' => env('LARASLICE_COMPARE_ENV_PATH'),
        'rbac' => [
            'matrix' => [],
        ],
        // Role skeleton (Phase 0 item 6; Decision 15): the Studio's
        // server-side roles and the permission each requires.
        // Promote is NOT a Studio role — promotion is git + CI.
        // 'approve' (fix pass, Decision 13/16) is the HUMAN
        // out-of-band approver of agent write proposals: it exists
        // only on the Studio UI / CLI approval channels. No MCP
        // tool maps to it and agent principals can never hold it —
        // WriteApprovalStore refuses `agent:*` approvers outright.
        // SecAdmin / Auditor are defined by the Studio Security
        // Baseline (Decision 17), not here.
        'roles' => [
            'view' => 'studio.access',
            'draft' => 'studio.blueprint',
            'generate' => 'studio.create',
            'apply' => 'studio.blueprint',
            'operate' => 'studio.migrate',
            'approve' => 'studio.approve',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | AI Engine & MCP (Model Context Protocol) Integration
    |--------------------------------------------------------------------------
    |
    | Native AI support for Laravel 13+:
    | - AI-assisted slice generation (`php artisan slice:ai "prompt"`)
    | - Model Context Protocol (MCP) server for IDE agents (Cursor, Antigravity, Claude)
    | - Automated DTO & test generation
    | - Semantic Vector Search & Embeddings
    |
    */
    'governance' => [
        'policy_path' => env('LARASLICE_POLICY_PATH'),
    ],

    'ai' => [
        // CLI seat-as-provider (Phase 2 Item 8): invokes local CLI agent binaries in
        // non-interactive mode (claude / codex / agy) with automatic HTTP provider fallback.
        'cli_seats' => [
            'default_fallback_http' => env('LARASLICE_AI_CLI_FALLBACK', true),
            // Seconds one seat call may take (agent CLIs are slower than APIs).
            'timeout' => (int) env('LARASLICE_AI_CLI_TIMEOUT', 180),
            // Home directory the seat CLIs resolve auth/config from. Web
            // workers often lack HOME in $_SERVER; set this when the seat
            // login lives under a different account than the web worker.
            'home' => env('LARASLICE_AI_CLI_HOME'),
            // Args are the seat's non-interactive, read-only invocation. The
            // engine appends the prompt channel per seat (stdin / --print).
            'claude' => ['command' => env('LARASLICE_CLI_CLAUDE', 'claude'), 'args' => ['-p', '--output-format', 'text']],
            'codex' => ['command' => env('LARASLICE_CLI_CODEX', 'codex'), 'args' => ['exec', '--sandbox', 'read-only', '--skip-git-repo-check', '--ephemeral', '--color', 'never']],
            'agy' => ['command' => env('LARASLICE_CLI_AGY', 'agy'), 'args' => ['--mode', 'plan', '--sandbox']],
        ],
        // Outbound provider requests: seconds before giving up, and retries on connection errors, 429 and 5xx
        'http' => [
            'timeout' => (int) env('LARASLICE_AI_TIMEOUT', 60),
            'retries' => (int) env('LARASLICE_AI_RETRIES', 2),
        ],
        // Provider credentials are read from the environment here only; keys saved
        // from the AI settings page are stored encrypted in the settings table.
        'providers' => [
            'opencode' => [
                'key' => env('OPENCODE_API_KEY'),
                'model' => env('OPENCODE_MODEL'),
            ],
            'openai' => [
                'key' => env('OPENAI_API_KEY'),
                'model' => env('OPENAI_MODEL'),
            ],
            'anthropic' => [
                'key' => env('ANTHROPIC_API_KEY'),
                'model' => env('ANTHROPIC_MODEL'),
            ],
            'gemini' => [
                'key' => env('GEMINI_API_KEY'),
                'model' => env('GEMINI_MODEL'),
            ],
            'openrouter' => [
                'key' => env('OPENROUTER_API_KEY'),
                'model' => env('OPENROUTER_MODEL'),
            ],
            'ollama' => [
                'endpoint' => env('OLLAMA_ENDPOINT'),
                'model' => env('OLLAMA_MODEL'),
            ],
        ],

        // Two-phase confirmation for AI writes (Proposal #4;
        // Decision 13 as closed by the fix pass): an AI-initiated
        // write never executes in one step. On MCP the first call
        // records a server-side proposal and returns only its ID —
        // approval happens OUT OF BAND by a different principal
        // (Studio → Operate → Approvals, or `slice:approve`), and
        // only a repeat call carrying the proposal ID — same
        // arguments, same environment, before expiry — executes,
        // at most once. (The Explorer seat, a signed-in human's
        // own browser, keeps its signed-token flow.) The TTL is
        // server-side configuration, never a model choice.
        'confirmation' => [
            'ttl_seconds' => (int) env('LARASLICE_AI_CONFIRMATION_TTL', 300),
        ],

        // The principal name recorded as proposer for MCP writes
        // on the user-less stdio channel. `agent:*` principals
        // may propose but can never approve (WriteApprovalStore).
        'agent_principal' => env('LARASLICE_AI_AGENT_PRINCIPAL', 'agent:mcp-stdio'),

        // Declaration loop (MCP validate/draft/diff/plan/apply/undo):
        // every apply is journalled so the last one can be undone.
        // Null = storage/app/laraslice/apply-journal.json.
        'apply_journal_path' => env('LARASLICE_APPLY_JOURNAL_PATH'),

        // Tables the copilot may never read rows from or insert into.
        'protected_tables' => [
            'users', 'user_*', 'roles', 'permissions', 'role_user', 'permission_role',
            'settings', 'password_reset_tokens', 'personal_access_tokens', 'sessions',
            'migrations', 'jobs', 'failed_jobs', 'job_batches', 'cache', 'cache_locks',
            'laraslice_audit_logs',
        ],

        // HTTP endpoint for IDE agents. Off by default; authenticate with a Sanctum
        // bearer token. The `php artisan laraslice:mcp` stdio server is unaffected.
        'mcp_server' => [
            'enabled' => (bool) env('LARASLICE_MCP_ENABLED', false),
            'route' => '/.well-known/mcp',
            'middleware' => ['api', 'auth:sanctum'],
        ],

        // The discovery ladder's per-tier shape (Proposals #1–#3):
        // how much of the metadata projection a consumer at each
        // capability tier is handed per step. Harness fit is per
        // model (Harness Leaderboard evidence, compilation §3.17),
        // so ladder depth and payload sizes are tuned per tier —
        // never one shape assumed for all.
        //
        //   frontier   hosted frontier APIs (200K-class windows)
        //   free       free API tiers (OpenCode free, Gemini
        //              Flash-Lite — the in-app Copilot's configured
        //              providers today, so in-app consumers run
        //              at this tier)
        //   webgpu     browser-local models (WebLLM-class, ~8K)
        //   on_device  phone/on-device models (the 4K floor)
        //
        // index: rows = the tabular index payload; names = slice
        // names grouped by domain; domain_names = names for the
        // touched slices' domains only; summary = counts only.
        'ladder' => [
            'tier' => env('LARASLICE_AI_LADDER_TIER', 'free'),
            'tiers' => [
                'frontier' => ['context_tokens' => 200000, 'index' => 'rows', 'per_page' => 250, 'max_describes' => 4, 'describe_ui' => false],
                'free' => ['context_tokens' => 32000, 'index' => 'names', 'per_page' => 60, 'max_describes' => 2, 'describe_ui' => false],
                'webgpu' => ['context_tokens' => 8192, 'index' => 'domain_names', 'per_page' => 24, 'max_describes' => 1, 'describe_ui' => false],
                'on_device' => ['context_tokens' => 4096, 'index' => 'summary', 'per_page' => 12, 'max_describes' => 1, 'describe_ui' => false],
            ],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Multi-Tenancy & SaaS Isolation
    |--------------------------------------------------------------------------
    |
    | Pluggable multi-tenant scoping. When enabled, models using HasTenant
    | automatically filter queries by the tenant key (e.g. company_id or tenant_id).
    |
    */
    'tenancy' => [
        'enabled' => (bool) env('LARASLICE_TENANCY_ENABLED', false),
        'tenant_key' => env('LARASLICE_TENANT_KEY', 'company_id'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Access Policy (G3)
    |--------------------------------------------------------------------------
    |
    | The platform grant (super-admin / super-dev) is a policy, not a
    | bypass: per-person revokes bind it, and the abilities listed
    | here additionally require a fresh MFA step-up before the grant
    | allows them (Access::markStepUp records the step-up). Hosts
    | with older published configs simply get the defaults (no
    | step-up abilities) — the keys are read with defaults.
    */
    'access' => [
        'step_up_abilities' => array_values(array_filter(array_map('trim', explode(',', (string) env('LARASLICE_STEP_UP_ABILITIES', ''))))),
        'step_up_freshness_minutes' => (int) env('LARASLICE_STEP_UP_FRESHNESS_MINUTES', 15),
        // super-dev reach: 'platform' (default) = studio/system/users/roles/
        // ai/platform abilities only, never business data. 'all' restores
        // the legacy whole-system developer master key — explicit opt-in.
        'super_dev_scope' => env('LARASLICE_SUPER_DEV_SCOPE', 'platform'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Party Domain (SliceContract Party slice, declaration 0.1.0)
    |--------------------------------------------------------------------------
    |
    | The Party slice ships inert: its tables and models exist, but
    | no behaviour attaches to Users until the domain is enabled —
    | normally by the declared activation step (`slice:party-activate`,
    | which persists the flag in settings and wins over this key).
    | Hosts with older published configs are unaffected: the gate
    | falls back to LARASLICE_PARTY_ENABLED when this key is absent.
    */
    'party' => [
        'enabled' => (bool) env('LARASLICE_PARTY_ENABLED', false),
    ],

    /*
    |--------------------------------------------------------------------------
    | Webhooks (SliceContract Webhooks slice, declaration 0.1.0)
    |--------------------------------------------------------------------------
    |
    | The slice's HTTP surface ships inert behind the gate
    | (LARASLICE_WEBHOOKS_ENABLED, default false). Delivery uses
    | the backoff schedule 60s/300s/1500s (capped) and dead-letters
    | after max_attempts. http URLs are rejected unless
    | allow_insecure_local is true AND the host is loopback.
    */
    'webhooks' => [
        'enabled' => (bool) env('LARASLICE_WEBHOOKS_ENABLED', false),
        'max_attempts' => (int) env('LARASLICE_WEBHOOKS_MAX_ATTEMPTS', 5),
        'allow_insecure_local' => (bool) env('LARASLICE_WEBHOOKS_ALLOW_INSECURE_LOCAL', false),
        'replay_window_seconds' => (int) env('LARASLICE_WEBHOOKS_REPLAY_WINDOW_SECONDS', 300),
        // Declared retry schedule (seconds between attempts).
        // The Settings workspace (Webhooks section) may override
        // each step within the resolver's ceilings — this array
        // is the declaration those overrides fall back to.
        'backoff' => [60, 300, 1500],
    ],

    /*
    |--------------------------------------------------------------------------
    | Users (SliceContract Users slice, declaration 0.1.0)
    |--------------------------------------------------------------------------
    |
    | Purge retention (R7): whether an anonymised principal may
    | be purged at all. FAIL CLOSED — with no declaration, purge
    | is always rejected. Declare ONE of:
    |   - ['min_anonymised_days' => 30] — purge once a principal
    |     has been anonymised for at least that many days;
    |   - a Closure(User): bool — the application's own policy
    |     hook (outranks every other layer).
    | The Settings workspace (Users section) can also set the
    | day count operationally, within the resolver's ceiling;
    | it never overrides a declared Closure.
    */
    'users' => [
        'purge_retention' => null,
        // Hosts that provide their own principal registry
        // (e.g. a tenant-scoped invite/status screen) switch
        // the core Users directory CRUD off so no parallel
        // duplicate surface stays registered. MFA, devices,
        // security logs and self-service settings stay on.
        // Pair with laraslice.admin.contributions.Users.url.
        'web_ui_enabled' => (bool) env('LARASLICE_USERS_WEB_UI_ENABLED', true),
    ],

    /*
    |--------------------------------------------------------------------------
    | Admin Mode contributions (13 core slices)
    |--------------------------------------------------------------------------
    |
    | The system sidebar is derived from
    | LaraSlice\Support\AdminContributions — every core slice
    | linked when its route is registered, or shown gated-off
    | with its named reason and Settings toggle. A host may
    | override one slice's contribution URL/label when it
    | provides that surface itself:
    |
    |   'contributions' => ['Users' => ['url' => '/admin?screen=users']],
    |
    */
    'admin' => [
        'contributions' => [],
    ],

    /*
    |--------------------------------------------------------------------------
    | Notifications (SliceContract Notifications slice, declaration 0.1.0)
    |--------------------------------------------------------------------------
    |
    | The slice's HTTP surface ships inert behind the gate
    | (LARASLICE_NOTIFICATIONS_ENABLED, default false). Types are
    | declared DATA (registry): name → allowed channels (inapp /
    | mail only), template key, optional default preferences.
    | Templates are DATA too: subject/body with {placeholder}
    | substitution; a row in notification_templates overrides the
    | config template of the same key. Per-user preferences and
    | digest delivery are stored per user (NT-R4/R6).
    */
    'notifications' => [
        'enabled' => (bool) env('LARASLICE_NOTIFICATIONS_ENABLED', false),
        'types' => [
            'welcome' => ['channels' => ['inapp', 'mail'], 'template' => 'welcome'],
            'security.alert' => ['channels' => ['inapp', 'mail'], 'template' => 'security_alert'],
            'announcement' => ['channels' => ['inapp', 'mail'], 'template' => 'announcement'],
            'inapp.only' => ['channels' => ['inapp'], 'template' => 'inapp_only'],
        ],
        'templates' => [
            'welcome' => ['subject' => 'Welcome, {name}!', 'body' => 'Hello {name}, welcome aboard.'],
            'security_alert' => ['subject' => 'Security alert', 'body' => 'Alert: {detail}'],
            'announcement' => ['subject' => 'Announcement: {title}', 'body' => '{title}: {body}'],
            'inapp_only' => ['subject' => '{title}', 'body' => '{body}'],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | File/Media (SliceContract File/Media slice, declaration 0.1.0)
    |--------------------------------------------------------------------------
    |
    | The slice's HTTP surface ships inert behind the gate
    | (LARASLICE_MEDIA_ENABLED, default false). Upload posture is
    | the B2 posture: extension allowlist + sniffed-MIME match
    | (mime_map), size cap, NON-public disk only ('public' config
    | is refused and falls back to local), generated stored
    | filenames, per-owner quotas (0 = unlimited), sha256
    | checksums, authorised-only download — no public URLs.
    | require_scan: when true and no real VirusScanner is bound
    | (the shipped NoOpVirusScanner is a NO-OP allow that performs
    | NO scanning), uploads are rejected fail-closed.
    */
    'media' => [
        'enabled' => (bool) env('LARASLICE_MEDIA_ENABLED', false),
        'disk' => env('LARASLICE_MEDIA_DISK', 'local'),
        'mime_map' => [
            'pdf' => 'application/pdf',
            'png' => 'image/png',
            'jpg' => 'image/jpeg',
            'jpeg' => 'image/jpeg',
            'gif' => 'image/gif',
            'webp' => 'image/webp',
            'txt' => 'text/plain',
            'csv' => 'text/csv',
            'zip' => 'application/zip',
        ],
        'max_file_bytes' => (int) env('LARASLICE_MEDIA_MAX_BYTES', 10485760),
        'quota_bytes' => (int) env('LARASLICE_MEDIA_QUOTA_BYTES', 0),
        'quota_files' => (int) env('LARASLICE_MEDIA_QUOTA_FILES', 0),
        'require_scan' => (bool) env('LARASLICE_MEDIA_REQUIRE_SCAN', false),
        // Declaration 0.2.0 (FM-R4/R7/R10/R11): quotas count
        // ORIGINALS only — variants never consume quota.
        // Variants are generated by the GD generator, queued:
        // kind => max edge px. Decode-bomb guards below.
        'auto_variant' => (bool) env('LARASLICE_MEDIA_AUTO_VARIANT', true),
        'variant_kinds' => ['thumb' => 320],
        'variant_max_pixels' => (int) env('LARASLICE_MEDIA_VARIANT_MAX_PIXELS', 40000000),
        'variant_max_dimension' => (int) env('LARASLICE_MEDIA_VARIANT_MAX_DIMENSION', 12000),
    ],

    /*
    |--------------------------------------------------------------------------
    | Queues/Jobs (SliceContract Queues/Jobs slice, declaration 0.1.0)
    |--------------------------------------------------------------------------
    |
    | Governance over Laravel's OWN queue tables (jobs /
    | failed_jobs) — no parallel store. The documented default
    | queue driver is DATABASE (QUEUE_CONNECTION=database in the
    | host app); no Redis or broker is required.
    |
    | Run a worker for the governed queues:
    |   php artisan queue:work --queue=notifications,webhooks,reports,default
    |
    | The slice's HTTP surface ships inert behind the gate
    | (LARASLICE_QUEUES_ENABLED, default false). While the gate
    | is on, the Notifications NT-R7 dispatch port is rebound to
    | the queue-backed QJ dispatcher. The registry is policy AS
    | DATA: name / job class / queue / max attempts / timeout
    | seconds / backoff seconds. Jobs with no entry dispatch
    | under default_policy and are flagged unregistered.
    */
    'queues' => [
        'enabled' => (bool) env('LARASLICE_QUEUES_ENABLED', false),
        'default_policy' => ['queue' => 'default', 'attempts' => 3, 'timeout' => 60, 'backoff' => [10, 60, 300]],
        'registry' => [
            ['name' => 'notifications.digest.flush', 'job' => FlushNotificationDigest::class, 'queue' => 'notifications', 'attempts' => 3, 'timeout' => 120, 'backoff' => [10, 60]],
            ['name' => 'webhooks.delivery.deliver', 'job' => DeliverWebhookDelivery::class, 'queue' => 'webhooks', 'attempts' => 5, 'timeout' => 60, 'backoff' => [60, 300, 1500]],
            ['name' => 'reports.generate', 'job' => 'GenerateReport', 'queue' => 'reports', 'attempts' => 2, 'timeout' => 300, 'backoff' => [30]],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Data Import (SliceContract Data Import slice, declaration 0.1.0)
    |--------------------------------------------------------------------------
    |
    | Tabular imports (CSV + XLSX) under DEFINITIONS AS DATA:
    | target slice, field list, mapping (source column => target
    | field + declared transform: trim / lower / int / date /
    | hash-verifier), natural key, duplicate mode (skip|update),
    | required fields and verifier fields. Every cell passes the
    | B9 formula sanitiser on the way in; verifier columns route
    | through the B15 hash floor (below-floor → quarantined row).
    | Files live on a NON-public disk under a size cap. The
    | slice's HTTP surface ships inert behind the gate
    | (LARASLICE_DATAIMPORT_ENABLED, default false).
    */
    'dataimport' => [
        'enabled' => (bool) env('LARASLICE_DATAIMPORT_ENABLED', false),
        'disk' => env('LARASLICE_DATAIMPORT_DISK', 'local'),
        'max_file_bytes' => (int) env('LARASLICE_DATAIMPORT_MAX_BYTES', 5242880),
        'definitions' => [
            'users_import' => [
                'target' => 'users',
                'fields' => ['name', 'email', 'password', 'status'],
                'mapping' => [
                    'Name' => ['field' => 'name', 'transform' => 'trim'],
                    'Email' => ['field' => 'email', 'transform' => 'lower'],
                    'Password' => ['field' => 'password', 'transform' => 'hash-verifier'],
                    'Status' => ['field' => 'status', 'transform' => 'trim'],
                ],
                'natural_key' => ['email'],
                'mode' => 'skip',
                'required' => ['name', 'email'],
                'verifier_fields' => ['password'],
            ],
            'users_update_import' => [
                'target' => 'users',
                'fields' => ['name', 'email', 'password', 'status'],
                'mapping' => [
                    'Name' => ['field' => 'name', 'transform' => 'trim'],
                    'Email' => ['field' => 'email', 'transform' => 'lower'],
                    'Password' => ['field' => 'password', 'transform' => 'hash-verifier'],
                    'Status' => ['field' => 'status', 'transform' => 'trim'],
                ],
                'natural_key' => ['email'],
                'mode' => 'update',
                'required' => ['name', 'email'],
                'verifier_fields' => ['password'],
            ],
        ],
    ],

    'porting' => [
        'allow_app_db_fallback' => (bool) env('LARASLICE_PORT_ALLOW_APP_DB_FALLBACK', false),
        // Comma-separated or array of table prefixes stripped from slice names (Dolibarr llx_, WP wp_)
        'strip_table_prefixes' => array_values(array_filter(array_map('trim', explode(',', (string) env('LARASLICE_PORT_STRIP_PREFIXES', 'llx_,wp_'))))),
        'source_connection' => env('LARASLICE_PORT_SOURCE_CONNECTION'),
        // Opt-in target table prefix for source-driven ports (slice:port --table-prefix=):
        // every ported table lands as {prefix}{table} so a port can coexist with
        // tables an earlier port or the host app already owns. Framework
        // auth/merge tables (users, roles, permissions, ...) are never prefixed.
        'table_prefix' => (string) env('LARASLICE_PORT_TABLE_PREFIX', ''),
    ],

    /*
    |--------------------------------------------------------------------------
    | Observability (OTel contract, P1)
    |--------------------------------------------------------------------------
    | Correlation ids (W3C traceparent + X-Request-Id) are on by default
    | and stay in-process: response headers + log context. EXPORT IS OFF
    | BY DEFAULT — nothing leaves the host until exporter is explicitly
    | set to otlp-http with an endpoint. Attributes pass a privacy gate
    | (no email/name/token/IP/user-agent/query/body; see
    | AttributeSanitizer). Sample ratio applies to root traces only;
    | an upstream sampled flag is honoured (parent-based).
    */
    'observability' => [
        'enabled' => (bool) env('LARASLICE_OTEL_ENABLED', true),
        'exporter' => env('LARASLICE_OTEL_EXPORTER', 'null'), // null|memory|otlp-http
        'endpoint' => env('LARASLICE_OTEL_ENDPOINT', ''),
        'headers' => env('LARASLICE_OTEL_HEADERS', ''), // "k=v,k2=v2", never logged
        'timeout_seconds' => (float) env('LARASLICE_OTEL_TIMEOUT', 2.0),
        'sample_ratio' => (float) env('LARASLICE_OTEL_SAMPLE_RATIO', 1.0),
        'service_name' => env('LARASLICE_OTEL_SERVICE', env('APP_NAME', 'laraslice')),
        'service_version' => env('LARASLICE_OTEL_SERVICE_VERSION', ''),
    ],

    /*
    |--------------------------------------------------------------------------
    | Internationalisation (P1)
    |--------------------------------------------------------------------------
    | Shipped core locales en/ar/ur (ar+ur are RTL). Resolution:
    | ?lang= → session → cookie → (opt-in) Accept-Language → default.
    | Layouts must emit lang + dir from LocaleResolver and use logical
    | CSS properties (margin-inline-*, inset-inline-*, text-align:start)
    | so RTL is a direction flip, not a second stylesheet.
    */
    'i18n' => [
        'enabled' => (bool) env('LARASLICE_I18N_ENABLED', true),
        'supported' => array_values(array_filter(array_map('trim', explode(',', (string) env('LARASLICE_I18N_SUPPORTED', 'en,ar,ur'))))),
        'default' => env('LARASLICE_I18N_DEFAULT', env('APP_LOCALE', 'en')),
        'accept_language' => (bool) env('LARASLICE_I18N_ACCEPT_LANGUAGE', false),
        'icu_locales' => ['en' => 'en_GB', 'ar' => 'ar_AE-u-nu-arab', 'ur' => 'ur_PK-u-nu-arabext'],
    ],
];
