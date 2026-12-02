const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const root = process.argv[2] || '/var/www/html';
const read = name => {
    const path = `${root === '--docker' ? '/var/www/html' : root}/packages/Webkul/Admin/src/Resources/views/${name}.blade.php`;
    return root === '--docker' ? require('node:child_process').execFileSync('docker', ['exec','pescalead-app','cat',path], {encoding:'utf8'}) : fs.readFileSync(path, 'utf8');
};
const view = read('components/activities/index');
const lead = read('leads/view');
const action = read('components/activities/actions/activity');
const computed = vm.runInNewContext('({' + view.split('            computed: {')[1].split('                /**')[0] + '})');
const native = ['all','planned','note','call','meeting','lunch','file','email','system'];
function state(compactNavigation, extra) {
    const model = {compactNavigation, types: native.map(name => ({name, label: name})), extraTypes: extra.map(name => ({name, label: name}))};
    for (const [key, fn] of Object.entries(computed)) Object.defineProperty(model, key, {get: () => fn.call(model)});
    return model;
}
const grouped = state(true, ['description','commercial']);
assert.equal(grouped.primaryTabs.map(t => t.name).join(','), 'description,all,note');
assert.equal(grouped.overflowTabs.map(t => t.name).join(','), 'planned,interactions,file,email,commercial', 'Opportunity exposes one item for calls and meetings and no separate lunch or audit tabs');
assert.equal(grouped.primaryTabs[1].label, 'Atividades');
assert.equal(state(false, ['description']).availableTabs.map(t => t.name).join(','), native.concat('description').join(','), 'Do not change other CRM screens');
assert.match(lead, /<x-slot:commercial>[\s\S]*admin::leads\.view\.products[\s\S]*admin::leads\.view\.quotes[\s\S]*<\/x-slot>/, 'Include both commercial components in one slot');
assert.match(lead, /<x-admin::activities\.actions\.activity[^>]*:allow-lunch="false"/s);
assert.match(action, /v-for="type in selectableTypes"/);
assert.match(view, /<button[^>]*:aria-expanded="overflowOpen"/s);
const method = vm.runInNewContext('({' + view.split('            methods: {')[1].split('                onTabChange')[0] + '})').normalizeTab;
for (const [oldTab, groupedTab] of Object.entries({call:'interactions',meeting:'interactions',products:'commercial',quotes:'commercial',system:'all',lunch:'all'})) {
    assert.equal(method.call({compactNavigation:true,availableTabs:grouped.availableTabs},oldTab),groupedTab);
    assert.equal(method.call({compactNavigation:false},oldTab),oldTab);
}
console.log('Grouped opportunities navigation and legacy tab aliases verified');
