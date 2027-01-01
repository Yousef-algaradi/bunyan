// BUNYAN phase 4: independent 2D -> 3D transform layer.
//
// Input is the exact Plan Schema document the Konva 2D editor saves
// (schema v2; metres; origin top-left; x right, y down). Output is plain
// box geometry the Three.js view renders, so dimensions/positions/
// heights/thicknesses match the plan by construction — there is no
// separate model data. Schema v2 adds floors[].furniture[] items:
// {id, type, x, y, width, depth, rotation, locked, label} where x/y is
// the item centre in plan metres and rotation is in degrees (Konva
// convention), clockwise as seen from above in plan coordinates.
//
// Coordinate mapping (documented in docs/CALCULATIONS.md):
//   plan x (m, right)  -> 3D x (m)
//   plan y (m, down)   -> 3D z (m, depth)
//   floor elevation    -> 3D y (m, up); wall height rises along +y
// A wall is built from solid segments around its openings: full-height
// segments between openings, a sill segment below each window and a
// lintel segment above each opening. Opening boxes mark door/window
// locations in the same coordinates.

export function wallLength(wall) {
  return Math.hypot(wall.x2 - wall.x1, wall.y2 - wall.y1);
}

/**
 * Solid segments of one wall around its openings.
 * Each segment: {start, end, bottom, top} in metres along the wall
 * (start/end = distance from wall start) and vertically (bottom/top
 * above the floor). Segment lengths/heights are exact plan values.
 */
export function wallSegments(wall) {
  const length = wallLength(wall);
  const height = wall.height;
  const openings = [...(wall.openings || [])].sort((a, b) => a.offset - b.offset);
  const segments = [];
  let cursor = 0;
  for (const opening of openings) {
    const start = opening.offset;
    const end = opening.offset + opening.width;
    if (start > cursor) {
      segments.push({ start: cursor, end: start, bottom: 0, top: height, kind: 'wall' });
    }
    const sill = opening.sill_height || 0;
    if (sill > 0) {
      segments.push({ start, end, bottom: 0, top: sill, kind: 'sill' });
    }
    const lintelBottom = sill + opening.height;
    if (lintelBottom < height) {
      segments.push({ start, end, bottom: lintelBottom, top: height, kind: 'lintel' });
    }
    cursor = Math.max(cursor, end);
  }
  if (cursor < length) {
    segments.push({ start: cursor, end: length, bottom: 0, top: height, kind: 'wall' });
  }
  return segments;
}

/** Point at distance d along a wall, in plan coordinates (metres). */
export function pointAlongWall(wall, d) {
  const length = wallLength(wall);
  const t = length === 0 ? 0 : d / length;
  return {
    x: wall.x1 + (wall.x2 - wall.x1) * t,
    y: wall.y1 + (wall.y2 - wall.y1) * t,
  };
}

/**
 * Converts a wall segment to a 3D box description:
 * size = [along-wall length, vertical height, thickness] (metres),
 * center = [x, y-up, z] where z is the plan y, rotationY aligns the
 * box with the wall direction.
 */
export function segmentBox(wall, segment, elevation = 0) {
  const mid = pointAlongWall(wall, (segment.start + segment.end) / 2);
  const angle = Math.atan2(wall.y2 - wall.y1, wall.x2 - wall.x1);
  return {
    size: [segment.end - segment.start, segment.top - segment.bottom, wall.thickness],
    center: [mid.x, elevation + (segment.bottom + segment.top) / 2, mid.y],
    rotationY: -angle,
    kind: segment.kind,
    wallId: wall.id,
  };
}

/** Door/window marker box in the opening space, same mapping as walls. */
export function openingBox(wall, opening, elevation = 0) {
  const segment = {
    start: opening.offset,
    end: opening.offset + opening.width,
    bottom: opening.sill_height || 0,
    top: (opening.sill_height || 0) + opening.height,
    kind: opening.type,
  };
  const box = segmentBox(wall, segment, elevation);
  // Slightly thinner than the wall so the opening reads clearly.
  box.size[2] = Math.max(0.02, wall.thickness * 0.4);
  box.openingId = opening.id;
  return box;
}

/** Furniture types schema v2 may carry; unknown types render as a block. */
export const FURNITURE_TYPES = [
  'sofa', 'armchair', 'bed', 'table', 'dining_table', 'chair', 'wardrobe',
  'desk', 'kitchen_counter', 'bathroom_fixture', 'stair', 'tv_unit', 'rug',
];

/**
 * Furniture item -> 3D placement. Plan x -> 3D x, plan y -> 3D z.
 * Schema v2 stores x/y as the item's TOP-LEFT corner (same convention as
 * rooms, the editor and the plan generator), so the 3D centre is
 * x + width/2, y + depth/2. Rotation (degrees, clockwise from above in
 * plan space where y points down) becomes rotationY with flipped sign,
 * the same convention segmentBox uses for walls.
 */
export function furnitureTransform(item, elevation = 0) {
  const rotation = Number(item.rotation) || 0;
  const rotationY = -rotation * Math.PI / 180;
  const width = Math.max(0.05, Number(item.width) || 0.5);
  const depth = Math.max(0.05, Number(item.depth) || 0.5);
  return {
    id: item.id,
    type: FURNITURE_TYPES.includes(item.type) ? item.type : 'block',
    label: item.label || '',
    locked: Boolean(item.locked),
    center: [(Number(item.x) || 0) + width / 2, elevation, (Number(item.y) || 0) + depth / 2],
    size: [width, depth],
    rotationY: rotationY === 0 ? 0 : rotationY, // avoid -0
  };
}

/**
 * Heuristic exterior-wall test: both endpoints lie on (within 0.3 m of)
 * the same edge of the floor bounds. Used only to pick the exterior
 * paint colour; L-shaped plans may classify a notch wall as interior.
 */
export function isExteriorWall(wall, bounds) {
  if (!bounds) return false;
  const tol = 0.3;
  const onEdge = (value, edge) => Math.abs(value - edge) <= tol;
  return (onEdge(wall.y1, bounds.minY) && onEdge(wall.y2, bounds.minY))
    || (onEdge(wall.y1, bounds.maxY) && onEdge(wall.y2, bounds.maxY))
    || (onEdge(wall.x1, bounds.minX) && onEdge(wall.x2, bounds.minX))
    || (onEdge(wall.x1, bounds.maxX) && onEdge(wall.x2, bounds.maxX));
}

/** Bounding box of a floor from its walls and rooms (plan metres). */
export function floorBounds(floor) {
  let minX = Infinity, minY = Infinity, maxX = -Infinity, maxY = -Infinity;
  const include = (x, y) => {
    minX = Math.min(minX, x); minY = Math.min(minY, y);
    maxX = Math.max(maxX, x); maxY = Math.max(maxY, y);
  };
  for (const wall of floor.walls || []) {
    include(wall.x1, wall.y1);
    include(wall.x2, wall.y2);
  }
  for (const room of floor.rooms || []) {
    include(room.x, room.y);
    include(room.x + room.width, room.y + room.depth);
  }
  if (!Number.isFinite(minX)) return null;
  return { minX, minY, maxX, maxY, width: maxX - minX, depth: maxY - minY };
}

/**
 * Full plan -> geometry description. Slab/roof thickness is a visual
 * constant only (0.15 m) and is never used for quantities.
 */
export function planToGeometry(plan) {
  const groups = { walls: [], floors: [], openings: [], roofs: [], furniture: [] };
  const stats = { floors: 0, walls: 0, openings: 0, rooms: 0, furniture: 0, bounds: null };
  const rooms = [];
  const floorMeta = [];
  for (const floor of plan.floors || []) {
    stats.floors += 1;
    const elevation = floor.elevation || 0;
    floorMeta.push({
      id: floor.id, name: floor.name || `الطابق ${stats.floors}`,
      elevation, height: floor.height || 3.2,
    });
    const bounds = floorBounds(floor);
    if (bounds) {
      const slab = {
        size: [bounds.width, 0.15, bounds.depth],
        center: [(bounds.minX + bounds.maxX) / 2, elevation - 0.075, (bounds.minY + bounds.maxY) / 2],
        rotationY: 0, kind: 'slab', floorId: floor.id,
      };
      groups.floors.push(slab);
      groups.roofs.push({
        ...slab,
        center: [slab.center[0], elevation + floor.height + 0.075, slab.center[2]],
        kind: 'roof',
      });
      stats.bounds = stats.bounds === null ? { ...bounds } : {
        minX: Math.min(stats.bounds.minX, bounds.minX),
        minY: Math.min(stats.bounds.minY, bounds.minY),
        maxX: Math.max(stats.bounds.maxX, bounds.maxX),
        maxY: Math.max(stats.bounds.maxY, bounds.maxY),
      };
    }
    for (const room of floor.rooms || []) {
      stats.rooms += 1;
      groups.floors.push({
        size: [room.width, 0.02, room.depth],
        center: [room.x + room.width / 2, elevation + 0.01, room.y + room.depth / 2],
        rotationY: 0, kind: 'room-floor', floorId: floor.id, roomId: room.id,
      });
      rooms.push({
        id: room.id, name: room.name || 'غرفة', floorId: floor.id, elevation,
        center: [room.x + room.width / 2, room.y + room.depth / 2],
        width: room.width, depth: room.depth,
        area: room.width * room.depth,
      });
    }
    for (const wall of floor.walls || []) {
      stats.walls += 1;
      const exterior = isExteriorWall(wall, bounds);
      for (const segment of wallSegments(wall)) {
        const box = segmentBox(wall, segment, elevation);
        box.exterior = exterior;
        box.floorId = floor.id;
        groups.walls.push(box);
      }
      for (const opening of wall.openings || []) {
        stats.openings += 1;
        const box = openingBox(wall, opening, elevation);
        box.exterior = exterior;
        box.floorId = floor.id;
        groups.openings.push(box);
      }
    }
    for (const item of floor.furniture || []) {
      stats.furniture += 1;
      const placed = furnitureTransform(item, elevation);
      placed.floorId = floor.id;
      placed.floorHeight = floor.height || 3.2;
      groups.furniture.push(placed);
    }
  }
  if (stats.bounds) {
    stats.bounds.width = stats.bounds.maxX - stats.bounds.minX;
    stats.bounds.depth = stats.bounds.maxY - stats.bounds.minY;
  }
  return { groups, stats, rooms, floorMeta };
}
