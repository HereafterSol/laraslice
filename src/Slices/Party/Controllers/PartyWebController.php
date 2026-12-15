<?php

namespace LaraSlice\Slices\Party\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use LaraSlice\Core\Security\Access;
use LaraSlice\Slices\Party\Exceptions\PartyException;
use LaraSlice\Slices\Party\Models\Party;
use LaraSlice\Slices\Party\Models\PartyMembership;
// KNOWN-DEFERRED boundary coupling (owner hybrid decision,
// 10 Dec 2026): Party→Users imports stay until the identity
// decision at INSANIFI start. See SliceBoundaryTest deferrals.
use LaraSlice\Slices\Party\Models\PartyPrincipal;
use LaraSlice\Slices\Party\Services\PartyService;
use LaraSlice\Slices\Users\Models\User;

/**
 * Party slice — admin web UI (UI rebuild S1; benchmark: Stripe
 * customers record page + HubSpot companies relationship view).
 *
 * Party is the identity root of the architecture and previously
 * had NO surface at all. This controller provides the directory,
 * the record page (principal link, memberships, audit trail) and
 * a guided create. Lifecycle changes go through PartyService —
 * the UI never writes party state directly.
 */
class PartyWebController extends Controller
{
    private function requirePermission(Request $request, string $slug): void
    {
        $user = $request->user();
        abort_unless($user, 401);
        abort_unless(Access::allows($user, $slug), 403, 'Access Denied.');
    }

    private function actor(Request $request): string
    {
        return 'principal:'.$request->user()->id;
    }

    public function index(Request $request): View
    {
        $this->requirePermission($request, 'party.view');
        $query = Party::query()->withCount('memberships')->orderBy('name');
        if ($request->filled('q')) {
            $query->where('name', 'like', '%'.$request->input('q').'%');
        }
        if ($request->filled('type')) {
            $query->where('type', (string) $request->input('type'));
        }
        if ($request->filled('status')) {
            $query->where('status', (string) $request->input('status'));
        }

        return view('party::index', [
            'parties' => $query->paginate(25)->withQueryString(),
            'filters' => $request->only(['q', 'type', 'status']),
            'canManage' => Access::allows($request->user(), 'party.manage'),
        ]);
    }

    public function create(Request $request): View
    {
        $this->requirePermission($request, 'party.manage');

        return view('party::create');
    }

    public function linkPrincipal(Request $request, int $id): RedirectResponse
    {
        $this->requirePermission($request, 'party.manage');
        $party = Party::find($id);
        abort_unless($party, 404);
        $request->validate(['user_id' => ['required', 'integer']]);
        try {
            if (! $party->isPerson()) {
                throw PartyException::validation('party.link_requires_person', 'Only a Person party can be linked to a principal.');
            }
            if ($party->principalLink) {
                throw PartyException::conflict('party.link_conflict', 'This party is already linked to a principal.');
            }
            if (PartyPrincipal::where('principal_id', (int) $request->input('user_id'))->exists()) {
                throw PartyException::conflict('party.link_conflict', 'That principal is already linked to a party.');
            }
            PartyPrincipal::create([
                'party_id' => $party->id,
                'principal_id' => (int) $request->input('user_id'),
                'revision' => 1,
            ]);
        } catch (PartyException $e) {
            return back()->withErrors(['user_id' => $e->getMessage()]);
        }

        return back()->with('success', 'Login linked.');
    }

    public function revokeMembership(Request $request, int $id, int $membershipId): RedirectResponse
    {
        $this->requirePermission($request, 'party.manage');
        $membership = PartyMembership::where('id', $membershipId)
            ->where(function ($q) use ($id) {
                $q->where('container_party_id', $id)->orWhere('member_party_id', $id);
            })->first();
        abort_unless($membership, 404);
        try {
            PartyService::revokeMembership($membership, $this->actor($request), $membership->revision);
        } catch (PartyException $e) {
            return back()->withErrors(['membership' => $e->getMessage()]);
        }

        return back()->with('success', 'Membership revoked.');
    }

    public function store(Request $request): RedirectResponse
    {
        $this->requirePermission($request, 'party.manage');
        $request->validate([
            'type' => ['required', 'in:person,organization'],
            'name' => ['required', 'string', 'max:255'],
            'subtype' => ['nullable', 'string', 'max:100'],
            'principal_id' => ['nullable', 'integer'],
        ]);
        try {
            $party = PartyService::createParty([
                'type' => $request->input('type'),
                'name' => $request->input('name'),
                'subtype' => $request->input('subtype'),
                'principalId' => $request->input('principal_id') ? (int) $request->input('principal_id') : null,
            ], $this->actor($request));
        } catch (PartyException $e) {
            return back()->withErrors(['name' => $e->getMessage()])->withInput();
        }

        return redirect()->route('parties.show', $party->id)->with('success', 'Party created.');
    }

    public function show(Request $request, int $id): View
    {
        $this->requirePermission($request, 'party.view');
        $party = Party::with(['principalLink', 'memberships.memberParty', 'memberOf.containerParty'])->find($id);
        abort_unless($party, 404);

        $principalUser = null;
        if ($party->principalLink) {
            $principalUser = User::find($party->principalLink->principal_id);
        }

        $trail = DB::table('laraslice_audit_logs')
            ->where('entity_type', 'party')->where('entity_id', (string) $id)
            ->orderByDesc('id')->limit(20)->get();

        return view('party::show', [
            'party' => $party,
            'principalUser' => $principalUser,
            'trail' => $trail,
            'canManage' => Access::allows($request->user(), 'party.manage'),
            'transitions' => Party::TRANSITIONS[$party->status] ?? [],
        ]);
    }

    public function transition(Request $request, int $id): RedirectResponse
    {
        $this->requirePermission($request, 'party.manage');
        $party = Party::find($id);
        abort_unless($party, 404);
        $request->validate(['to' => ['required', 'string']]);
        try {
            PartyService::transition($party, (string) $request->input('to'), $this->actor($request), $party->revision);
        } catch (PartyException $e) {
            return back()->withErrors(['to' => $e->getMessage()]);
        }

        return back()->with('success', 'Party status updated.');
    }
}
