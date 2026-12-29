import test from 'node:test';
import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
const source=process.env.LS_SETTINGS_TEST_SOURCE ?? readFileSync(new URL('../../src/Wizard/views/settings-hub.blade.php',import.meta.url),'utf8');
// Scope the generic catch-all, not already-labelled bytes/color fields.
const selectAt=source.indexOf("@if($field['type'] === 'select')");
const start=source.lastIndexOf('\n                                @else\n',selectAt);
const end=source.indexOf("@if($field['help'])<p",selectAt);
const block=selectAt>=0 && start>=0 && end>selectAt ? source.slice(start,end) : '';
assert.ok(block,'generic settings field branch required');
const fieldId='fld-{{ $field[\'handle\'] }}';
test('scalar label binds to the rendered field ID',()=>assert.ok(block.includes('for="'+fieldId+'"')));
for(const [label,tag] of [['select','<select'],['textarea','<textarea'],['time','<input'],['secret','<input'],['text/number','<input']]){
  test('generic '+label+' control renders the matched ID',()=>{
    const suffix={select:' name=',textarea:' name=',time:' type="time"',secret:' type="password"','text/number':' type="{{ $field[\'type\']'}[label];
    assert.ok(block.includes(tag+' id="'+fieldId+'"'+suffix));
  });
}
test('roles checkbox group references a distinct matching label',()=>{
  assert.ok(block.includes('id="'+fieldId+'-label"'));
  assert.ok(block.includes('role="group" aria-labelledby="'+fieldId+'-label"'));
});
test('role checkbox names and secret field remain unchanged',()=>{
  assert.ok(block.includes('name="{{ $field[\'handle\'] }}[]"'));
  assert.ok(block.includes('name="{{ $field[\'handle\'] }}" value="" placeholder='));
});
