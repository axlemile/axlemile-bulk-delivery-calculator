/**
 * Cross-engine parity verification: runs identical bulk delivery quote cases
 * in both assets/axlemile-calc.js (Node) and PHP AxleMile_BDC_Calculator
 * to guarantee zero client/server math drift.
 */
'use strict';

const assert = require('assert');
const { execFileSync } = require('child_process');
const path = require('path');

const engine = require('../axlemile-bulk-delivery-calculator/assets/axlemile-calc.js');

const materials = [
	{ id: 'crushed-limestone-57', name: '#57 Crushed Limestone', lbs_per_cu_yd: 2700, unit_price: 48.0, price_unit: 'ton', supports_coverage: true },
	{ id: 'screened-topsoil', name: 'Screened Topsoil', lbs_per_cu_yd: 2200, unit_price: 36.0, price_unit: 'cu_yd', supports_coverage: true },
	{ id: 'hardwood-bark-mulch', name: 'Hardwood Bark Mulch', lbs_per_cu_yd: 800, unit_price: 38.0, price_unit: 'cu_yd', supports_coverage: true },
	{ id: 'bulk-rock-salt', name: 'Bulk Rock Salt', lbs_per_cu_yd: 2160, unit_price: 0.0, price_unit: 'ton', supports_coverage: false },
	{ id: 'seasoned-firewood', name: 'Seasoned Firewood', lbs_per_cu_yd: 3500, unit_price: 280.0, price_unit: 'cord', supports_coverage: false }
];

const fleet = [
	{ id: 'single-axle-dump', name: 'Single-Axle Dump', max_tons: 8.0, max_yards: 6.0, base_fee: 75.0, per_mile: 4.0, free_miles: 2.0, max_radius: 45.0 },
	{ id: 'tandem-dump', name: 'Tandem Dump', max_tons: 15.0, max_yards: 14.0, base_fee: 115.0, per_mile: 4.5, free_miles: 0.0, max_radius: 60.0 },
	{ id: 'tri-axle-dump', name: 'Tri-Axle Dump', max_tons: 22.0, max_yards: 18.0, base_fee: 155.0, per_mile: 5.0, free_miles: 5.0, max_radius: 75.0 }
];

const scenarios = [
	{ name: 'Limestone 10t @ 13.3mi', materialId: 'crushed-limestone-57', qty: 10, unit: 'ton', miles: 13.3, pref: '' },
	{ name: 'Limestone 10yd @ 13.3mi', materialId: 'crushed-limestone-57', qty: 10, unit: 'cu_yd', miles: 13.3, pref: '' },
	{ name: 'Limestone 20t @ 15mi', materialId: 'crushed-limestone-57', qty: 20, unit: 'ton', miles: 15.0, pref: '' },
	{ name: 'Limestone 35t @ 10mi (multi-trip)', materialId: 'crushed-limestone-57', qty: 35, unit: 'ton', miles: 10.0, pref: '' },
	{ name: 'Mulch 12yd @ 10mi (volume bound)', materialId: 'hardwood-bark-mulch', qty: 12, unit: 'cu_yd', miles: 10.0, pref: '' },
	{ name: 'Salt 12t @ 1.5mi (delivery-only + free miles)', materialId: 'bulk-rock-salt', qty: 12, unit: 'ton', miles: 1.5, pref: '' },
	{ name: 'Firewood 2 cords @ 18mi', materialId: 'seasoned-firewood', qty: 2, unit: 'cord', miles: 18.0, pref: '' },
	{ name: 'Firewood 4 cords @ 22mi (multi-trip)', materialId: 'seasoned-firewood', qty: 4, unit: 'cord', miles: 22.0, pref: '' },
	{ name: 'Preferred Single-Axle override', materialId: 'crushed-limestone-57', qty: 10, unit: 'ton', miles: 10.0, pref: 'single-axle-dump' },
	{ name: 'Mid-radius 55mi excludes Single-Axle', materialId: 'screened-topsoil', qty: 4, unit: 'cu_yd', miles: 55.0, pref: '' },
	{ name: 'Out of radius 90mi', materialId: 'screened-topsoil', qty: 4, unit: 'cu_yd', miles: 90.0, pref: '' }
];

const phpBin = process.env.PHP_BIN || 'php';
const phpScript = `
define('ABSPATH', __DIR__ . '/');
require_once ${JSON.stringify(path.resolve(__dirname, '../axlemile-bulk-delivery-calculator/includes/class-axlemile-calculator.php'))};
$settings = json_decode(${JSON.stringify(JSON.stringify({ materials, fleet }))}, true);
$scenarios = json_decode(${JSON.stringify(JSON.stringify(scenarios))}, true);
$out = [];
foreach ($scenarios as $s) {
	$out[] = AxleMile_BDC_Calculator::calculate_quote($settings, $s['materialId'], $s['qty'], $s['unit'], $s['miles'], $s['pref']);
}
echo json_encode($out);
`;

const phpJson = execFileSync(phpBin, ['-r', phpScript], { encoding: 'utf8' });
const phpResults = JSON.parse(phpJson);

let passed = 0;
scenarios.forEach((sc, idx) => {
	const jsRes = engine.calculateQuote(materials, fleet, sc.materialId, sc.qty, sc.unit, sc.miles, sc.pref);
	const phpRes = phpResults[idx];

	assert.strictEqual(jsRes.ok, phpRes.ok, `[${sc.name}] ok mismatch`);
	if (!jsRes.ok) {
		assert.strictEqual(jsRes.error_code, phpRes.error_code, `[${sc.name}] error_code mismatch`);
		assert.strictEqual(jsRes.max_fleet_radius, phpRes.max_fleet_radius, `[${sc.name}] max_fleet_radius mismatch`);
	} else {
		assert.strictEqual(jsRes.material_cost, phpRes.material_cost, `[${sc.name}] material_cost mismatch`);
		assert.strictEqual(jsRes.has_material_price, phpRes.has_material_price, `[${sc.name}] has_material_price mismatch`);
		assert.strictEqual(jsRes.load.weight_tons, phpRes.load.weight_tons, `[${sc.name}] weight_tons mismatch`);
		assert.strictEqual(jsRes.load.cubic_yards, phpRes.load.cubic_yards, `[${sc.name}] cubic_yards mismatch`);
		assert.strictEqual(jsRes.recommended.truck_id, phpRes.recommended.truck_id, `[${sc.name}] recommended truck mismatch`);
		assert.strictEqual(jsRes.recommended.trips, phpRes.recommended.trips, `[${sc.name}] recommended trips mismatch`);
		assert.strictEqual(jsRes.recommended.binding_limit, phpRes.recommended.binding_limit, `[${sc.name}] binding_limit mismatch`);
		assert.strictEqual(jsRes.recommended.delivery_cost, phpRes.recommended.delivery_cost, `[${sc.name}] delivery_cost mismatch`);
		assert.strictEqual(jsRes.selected.truck_id, phpRes.selected.truck_id, `[${sc.name}] selected truck mismatch`);
		assert.strictEqual(jsRes.selected.delivery_cost, phpRes.selected.delivery_cost, `[${sc.name}] selected delivery_cost mismatch`);
		assert.strictEqual(jsRes.selected.total_cost, phpRes.selected.total_cost, `[${sc.name}] total_cost mismatch`);
	}
	passed += 1;
	console.log(`[PARITY PASS] ${sc.name}`);
});

console.log(`\nJS <-> PHP PARITY SUMMARY: ${passed}/${scenarios.length} scenarios identical.`);
