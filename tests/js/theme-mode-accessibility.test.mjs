import test from 'node:test';
import assert from 'node:assert/strict';
import vm from 'node:vm';
import {readFileSync} from 'node:fs';
const source=process.env.CF_THEME_TEST_SOURCE ?? readFileSync(new URL('../../src/Slices/Settings/Resources/views/theme.blade.php',import.meta.url),'utf8');
const section=source.split('<!-- 1. Mode (Light / Dark / System) -->')[1]?.split('<!-- 2. Base Color Palette (Grayscale family) -->')[0]??'';
const modes=['light','dark','system'];
const choices=[...section.matchAll(/<button\s+type="button"\s+@click="([^"]+)"[^>]*>/g)].map(m=>({tag:m[0],click:m[1],pressed:m[0].match(/:aria-pressed="([^"]+)"/)?.[1]}));
test('mode buttons belong to a named group, no unassociated label',()=>{
    assert.match(section,/<span id="cf-theme-mode-label"[^>]*>Mode<\/span>/);
    assert.match(section,/<div role="group" aria-labelledby="cf-theme-mode-label"/);
});
test('three actual mode actions remain distinct',()=>{
    assert.equal(choices.length,3);
    assert.deepEqual(choices.map(c=>c.click),modes.map(m=>"$store.theme.setMode('"+m+"')"));
});
for(const mode of modes){
    test('actual mode action and selected-state bindings: '+mode,()=>{
        const context={$store:{theme:{mode:'light',setMode(m){this.mode=m;}}}};
        const choice=choices.find(c=>c.click.endsWith("('"+mode+"')"));
        vm.runInNewContext(choice.click,context);
        assert.equal(context.$store.theme.mode,mode);
        const selected=choices.map(c=>{
            assert.ok(c.pressed,'mode button missing pressed binding');
            return vm.runInNewContext(c.pressed,context);
        });
        assert.deepEqual(selected,modes.map(m=>m===mode?'true':'false'));
    });
}
