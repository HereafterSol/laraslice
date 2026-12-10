<?php

namespace LaraSlice\Slices\Audit\Services;

use LaraSlice\Core\Audit\AuditChain as CoreAuditChain;

/**
 * Slice-level handle on the runtime hash chain (the canonical
 * implementation lives in Core, beside AuditLogger which writes
 * the chain). See Core AuditChain for the rules.
 */
class AuditChain extends CoreAuditChain
{
}
