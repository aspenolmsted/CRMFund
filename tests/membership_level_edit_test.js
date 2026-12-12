var file = new ActiveXObject('Scripting.FileSystemObject').OpenTextFile('modules\\fr_Memberships\\views\\view.edit.php', 1);
var source = file.ReadAll();
file.Close();
var match = source.match(/<<<'JS'\r?\n([\s\S]*?)\r?\nJS/);
if (!match) {
    throw new Error('Membership edit script not found');
}

var membershipDuesLookupError = 'Could not load dues';
var level = { value: 'original' };
var amount = { value: '99', parentNode: { appendChild: function (node) { errorNode = node; } } };
var editForm = { elements: { level_id: level, amount: amount } };
var errorNode = null;
var document = {
    forms: [editForm],
    createElement: function () { return { setAttribute: function () {}, textContent: '' }; }
};
var requests = [];
var tick;
function setInterval(callback) { tick = callback; }
function XMLHttpRequest() {
    requests.push(this);
    this.open = function (method, url) { this.url = url; };
    this.send = function () {};
}
var JSON = { parse: function (text) { return eval('(' + text + ')'); } };
function check(condition, message) { if (!condition) { throw new Error(message); } }
function reply(request, id, dues, status) {
    request.status = status || 200;
    request.responseText = '{"id":"' + id + '","dues_amount":"' + dues + '"}';
    request.onload();
}

eval(match[1]);
tick();
check(requests.length === 0 && amount.value === '99', 'Initial level must not overwrite saved amount');
level.value = 'first';
tick();
check(requests.length === 1 && requests[0].url.indexOf('id=first') !== -1, 'Selection must request dues');
reply(requests[0], 'first', '25,00');
check(amount.value === '25,00', 'Selection must set localized dues');
amount.value = '31';
level.value = 'second';
tick();
level.value = 'third';
tick();
reply(requests[1], 'second', '50');
check(amount.value === '31', 'A stale response must not overwrite the current amount');
reply(requests[2], 'third', '0,00');
check(amount.value === '0,00', 'Zero dues must be applied');
level.value = 'fourth';
tick();
amount.value = '12';
reply(requests[3], 'fourth', '100');
check(amount.value === '12', 'Manual edits during lookup must be preserved');
level.value = 'unavailable';
tick();
requests[4].status = 500;
requests[4].responseText = '{}';
requests[4].onload();
check(errorNode && errorNode.textContent === membershipDuesLookupError, 'Lookup failures must be visible');
level.value = '';
tick();
check(errorNode.textContent === '' && amount.value === '12', 'Clearing the level preserves dues and clears errors');
WScript.Echo('Membership edit view tests passed.');
