// Node test for the 2D -> 3D transform layer (phase 4).
// Run: node tests/js/plan-3d-transform.test.mjs
import assert from 'node:assert/strict';
import {
  wallLength, wallSegments, segmentBox, openingBox, floorBounds, planToGeometry,
  furnitureTransform, isExteriorWall, FURNITURE_TYPES,
} from '../../public/assets/js/plan-3d-transform.js';

const wall = {
  id: 'wall_1', x1: 0, y1: 0, x2: 10, y2: 0, height: 3.2, thickness: 0.2,
  openings: [
    { id: 'door_1', type: 'door', offset: 1, width: 0.9, height: 2.1, sill_height: 0 },
    { id: 'window_1', type: 'window', offset: 4, width: 1.5, height: 1.2, sill_height: 0.9 },
  ],
};

assert.equal(wallLength(wall), 10);

const segments = wallSegments(wall);
// Solid coverage along the wall must be exact: segments + openings = length,
// and every opening keeps its sill/lintel geometry.
const kinds = segments.map((s) => s.kind);
assert.deepEqual(kinds, ['wall', 'lintel', 'wall', 'sill', 'lintel', 'wall']);
assert.deepEqual(segments[0], { start: 0, end: 1, bottom: 0, top: 3.2, kind: 'wall' });
assert.deepEqual(segments[1], { start: 1, end: 1.9, bottom: 2.1, top: 3.2, kind: 'lintel' });
assert.deepEqual(segments[3], { start: 4, end: 5.5, bottom: 0, top: 0.9, kind: 'sill' });
assert.deepEqual(segments[4], { start: 4, end: 5.5, bottom: 2.1, top: 3.2, kind: 'lintel' });
assert.deepEqual(segments[5], { start: 5.5, end: 10, bottom: 0, top: 3.2, kind: 'wall' });

// Net solid face area from segments equals PHP WallCalculator net area:
// gross 32 - door 1.89 - window 1.8 = 28.31 m².
const netArea = segments.reduce((sum, s) => sum + (s.end - s.start) * (s.top - s.bottom), 0);
assert.ok(Math.abs(netArea - 28.31) < 1e-9, `net area ${netArea}`);

// Box mapping: plan x -> 3D x, plan y -> 3D z, height -> 3D y.
const firstBox = segmentBox(wall, segments[0], 0);
assert.deepEqual(firstBox.size, [1, 3.2, 0.2]);
assert.deepEqual(firstBox.center, [0.5, 1.6, 0]);
assert.equal(firstBox.rotationY, -0);

const verticalWall = { id: 'wall_2', x1: 10, y1: 0, x2: 10, y2: 8, height: 3.2, thickness: 0.2, openings: [] };
const verticalBox = segmentBox(verticalWall, wallSegments(verticalWall)[0], 3.2);
assert.deepEqual(verticalBox.size, [8, 3.2, 0.2]);
assert.deepEqual(verticalBox.center, [10, 3.2 + 1.6, 4]);
assert.ok(Math.abs(verticalBox.rotationY + Math.PI / 2) < 1e-12);

const door = openingBox(wall, wall.openings[0], 0);
assert.equal(door.kind, 'door');
assert.ok(Math.abs(door.size[0] - 0.9) < 1e-9 && door.size[1] === 2.1 && Math.abs(door.size[2] - 0.08) < 1e-9);
assert.ok(Math.abs(door.center[0] - 1.45) < 1e-9 && door.center[1] === 1.05 && door.center[2] === 0);

const plan = {
  schema_version: 1, unit: 'meter',
  floors: [{
    id: 'floor_1', name: 'الأرضي', elevation: 0, height: 3.2,
    walls: [wall, verticalWall],
    rooms: [{ id: 'room_1', name: 'مجلس', x: 0.2, y: 0.2, width: 5, depth: 4, height: 3.2 }],
  }],
};
assert.deepEqual(floorBounds(plan.floors[0]), { minX: 0, minY: 0, maxX: 10, maxY: 8, width: 10, depth: 8 });
const { groups, stats } = planToGeometry(plan);
assert.equal(stats.walls, 2);
assert.equal(stats.openings, 2);
assert.equal(stats.rooms, 1);
assert.equal(groups.walls.length, 7);
assert.equal(groups.openings.length, 2);
assert.equal(groups.floors.length, 2); // slab + room floor
assert.equal(groups.roofs.length, 1);
assert.equal(groups.roofs[0].center[1], 3.2 + 0.075);

// --- schema v2 furniture transform -------------------------------------
// x/y is the top-left corner (editor/generator convention), so the
// 3D centre is x+width/2, y+depth/2 (plan x -> 3D x, plan y -> 3D z),
// rotation is degrees clockwise from above -> negative rotationY.
const sofa = furnitureTransform(
  { id: 'f1', type: 'sofa', x: 3, y: 2, width: 2.2, depth: 0.95, rotation: 90, locked: true, label: 'كنبة' }, 3.2);
assert.equal(sofa.type, 'sofa');
assert.deepEqual(sofa.center, [4.1, 3.2, 2.475]);
assert.deepEqual(sofa.size, [2.2, 0.95]);
assert.ok(Math.abs(sofa.rotationY + Math.PI / 2) < 1e-12);
assert.equal(sofa.locked, true);
assert.equal(sofa.label, 'كنبة');

const unrotated = furnitureTransform({ id: 'f2', type: 'bed', x: 1, y: 1, width: 1.6, depth: 2 }, 0);
assert.equal(unrotated.rotationY, 0);
assert.equal(unrotated.locked, false);

// Unknown types degrade to a generic block; missing numbers get defaults.
const odd = furnitureTransform({ id: 'f3', type: 'piano' }, 0);
assert.equal(odd.type, 'block');
assert.deepEqual(odd.center, [0.25, 0, 0.25]);
assert.ok(odd.size[0] > 0 && odd.size[1] > 0);
assert.equal(FURNITURE_TYPES.length, 13);

// Exterior-wall heuristic: perimeter walls yes, interior partition no.
const bounds = floorBounds(plan.floors[0]);
assert.equal(isExteriorWall(wall, bounds), true); // y=0 top edge
assert.equal(isExteriorWall(verticalWall, bounds), true); // x=10 right edge
const partition = { id: 'wall_3', x1: 5, y1: 0, x2: 5, y2: 8, height: 3.2, thickness: 0.15, openings: [] };
assert.equal(isExteriorWall(partition, bounds), false);
assert.equal(isExteriorWall(wall, null), false);

// Full v2 plan: furniture group, rooms list and floor metadata.
const planV2 = {
  schema_version: 2, unit: 'meter',
  floors: [{
    id: 'floor_1', name: 'الأرضي', elevation: 0, height: 3.2,
    walls: [wall, verticalWall, partition],
    rooms: [{ id: 'room_1', name: 'مجلس', x: 0.2, y: 0.2, width: 5, depth: 4, height: 3.2 }],
    furniture: [
      { id: 'f1', type: 'sofa', x: 2.5, y: 1, width: 2.2, depth: 0.95, rotation: 0 },
      { id: 'f2', type: 'stair', x: 8, y: 4, width: 1.1, depth: 4.2, rotation: 180 },
    ],
  }],
};
const v2 = planToGeometry(planV2);
assert.equal(v2.stats.furniture, 2);
assert.equal(v2.groups.furniture.length, 2);
assert.equal(v2.groups.furniture[0].floorId, 'floor_1');
assert.equal(v2.groups.furniture[1].floorHeight, 3.2);
assert.ok(Math.abs(v2.groups.furniture[1].rotationY + Math.PI) < 1e-12);
assert.equal(v2.rooms.length, 1);
assert.equal(v2.rooms[0].name, 'مجلس');
assert.equal(v2.rooms[0].area, 20);
assert.deepEqual(v2.rooms[0].center, [2.7, 2.2]);
assert.deepEqual(v2.floorMeta, [{ id: 'floor_1', name: 'الأرضي', elevation: 0, height: 3.2 }]);
assert.ok(v2.groups.walls.some((box) => box.exterior === true));
assert.ok(v2.groups.walls.some((box) => box.exterior === false));
assert.ok(v2.groups.openings.every((box) => box.floorId === 'floor_1'));

console.log('plan-3d-transform: all assertions passed');
