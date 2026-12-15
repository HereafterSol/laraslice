<?php

namespace LaraSlice\Slices\Settings\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use LaraSlice\Core\Security\Access;
use LaraSlice\Slices\Settings\Models\Setting;
use LaraSlice\Support\SettingsUi;
use LaraSlice\Support\ThemeRuntime;

class ThemeWebController extends Controller
{
    /**
     * Render the interactive Theme Studio.
     */
    public function index(): View
    {
        return view('settings::theme');
    }

    /**
     * Persist the customizer theme server-side (Stage C-3).
     *
     * Before this, the Theme Studio wrote localStorage only:
     * the choice lived in one browser, and an admin could not
     * set a company-wide brand. The ten brand dimensions (see
     * SettingsUi::THEME_DIMENSIONS) now save to the Setting
     * store under `theme.*`; the shell seeds them into every
     * page and the theme store prefers them over localStorage.
     * `mode` (light/dark) is not saved — it stays personal.
     * A `reset: true` payload clears the saved theme instead.
     */
    public function save(Request $request): JsonResponse
    {
        $user = auth()->user();
        if (! $user) {
            abort(401, 'Unauthenticated.');
        }
        if (! Access::allows($user, ['settings.theme.edit', 'settings.edit'])) {
            abort(403, 'Access Denied: you do not have permission to manage system settings.');
        }

        if ($request->boolean('reset')) {
            Setting::query()->whereIn('key', array_map(fn ($d) => 'theme.'.$d, SettingsUi::THEME_DIMENSIONS))->delete();

            SettingsUi::forgetBoundSettings();

            return response()->json(['ok' => true, 'reset' => true]);
        }

        $rules = [];
        foreach (SettingsUi::THEME_DIMENSIONS as $dimension) {
            // Allow-list from the theme runtime contract: an
            // unknown value is a 422, never a persisted dead
            // attribute every visitor then inherits.
            $rules[$dimension] = ['sometimes', 'string', Rule::in(ThemeRuntime::DIMENSIONS[$dimension]['allowed'])];
        }
        $validated = $request->validate($rules);

        $saved = [];
        foreach ($validated as $dimension => $value) {
            Setting::set('theme.'.$dimension, (string) $value, 'theme');
            $saved[] = $dimension;
        }

        SettingsUi::forgetBoundSettings();

        return response()->json(['ok' => true, 'saved' => $saved, 'theme' => SettingsUi::savedTheme(), 'contract' => ThemeRuntime::CONTRACT_VERSION]);
    }

    /**
     * Theme Studio unify (Step 8): serve the SAME single-file
     * theme-editor-v3 every seat ships (resources/theme-editor/
     * theme-editor.html, md5-identical to the standalone/React
     * copies) inside the Studio, with a server-save bridge
     * injected at serve time so the shipped file stays
     * byte-identical across seats. The bridge adds one button:
     * POST the editor's design.slice.yaml to saveDesign().
     */
    public function editor(): Response
    {
        $html = (string) file_get_contents(__DIR__.'/../../../../resources/theme-editor/theme-editor.html');
        $bridge = '<script>(function(){var b=document.createElement("button");'
            .'b.className="btn";b.textContent="Save design.slice.yaml to server";'
            .'b.style.cssText="position:fixed;right:1rem;bottom:1rem;z-index:99";'
            .'b.onclick=function(){b.disabled=true;b.textContent="Saving…";'
            .'fetch('.json_encode(route('settings.theme.design.save')).',{method:"POST",'
            .'headers:{"Content-Type":"application/json","Accept":"application/json",'
            .'"X-CSRF-TOKEN":'.json_encode(csrf_token()).'},'
            .'body:JSON.stringify({yaml:yamlOut()})})'
            .'.then(function(r){if(!r.ok)throw new Error(r.status);return r.json();})'
            .'.then(function(j){b.textContent="✓ Saved ("+j.sha256.slice(0,8)+")";})'
            .'.catch(function(){b.textContent="Save failed — permission?";})'
            .'.finally(function(){b.disabled=false;});};'
            .'document.body.appendChild(b);})();</script>';
        $html = str_replace('</body>', $bridge.'</body>', $html);

        return response($html)->header('Content-Type', 'text/html; charset=UTF-8');
    }

    /**
     * Persist the editor's design.slice.yaml server-side.
     * Shape-checked (design: + tokens:, size cap) — full schema
     * validation stays with the design profile pipeline; a
     * malformed payload is a 422, never a stored dead theme.
     */
    public function saveDesign(Request $request): JsonResponse
    {
        $user = auth()->user();
        if (! $user) {
            abort(401, 'Unauthenticated.');
        }
        if (! Access::allows($user, ['settings.theme.edit', 'settings.edit'])) {
            abort(403, 'Access Denied: you do not have permission to manage system settings.');
        }
        $validated = $request->validate(['yaml' => ['required', 'string', 'max:65536']]);
        $yaml = $validated['yaml'];
        if (! preg_match('/^design:\s*$/m', $yaml) || ! str_contains($yaml, 'tokens:')) {
            return response()->json(['ok' => false, 'error' => 'Not a design.slice.yaml payload (design: + tokens: required).'], 422);
        }
        Setting::set('theme.design_yaml', $yaml, 'theme');
        SettingsUi::forgetBoundSettings();

        return response()->json(['ok' => true, 'sha256' => hash('sha256', $yaml), 'bytes' => strlen($yaml)]);
    }
}
