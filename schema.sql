-- =====================================================================
-- NORDHAVEN  |  schema.sql
-- Import via phpMyAdmin (Import tab) or:
--   C:\xampp\mysql\bin\mysql.exe -u root < schema.sql
-- Re-runnable: drops and recreates all tables.
-- =====================================================================

CREATE DATABASE IF NOT EXISTS nordhaven_db
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE nordhaven_db;

SET FOREIGN_KEY_CHECKS = 0;
DROP VIEW  IF EXISTS variant_stock_status;
DROP TABLE IF EXISTS order_items;
DROP TABLE IF EXISTS orders;
DROP TABLE IF EXISTS product_variants;
DROP TABLE IF EXISTS product_dimensions;
DROP TABLE IF EXISTS products;
DROP TABLE IF EXISTS rooms;
SET FOREIGN_KEY_CHECKS = 1;

-- ---------------------------------------------------------------------
-- rooms: powers room-based browsing and "Shop the Room" hero cards
-- ---------------------------------------------------------------------
CREATE TABLE rooms (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  slug        VARCHAR(60)  NOT NULL,
  name        VARCHAR(80)  NOT NULL,
  tagline     VARCHAR(160) NOT NULL DEFAULT '',
  hero_image  VARCHAR(255) NOT NULL DEFAULT '',
  sort_order  SMALLINT     NOT NULL DEFAULT 0,
  PRIMARY KEY (id),
  UNIQUE KEY uq_rooms_slug (slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- products: one row per product (finishes live in product_variants)
-- ---------------------------------------------------------------------
CREATE TABLE products (
  id                 INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  room_id            INT UNSIGNED  NOT NULL,
  slug               VARCHAR(100)  NOT NULL,
  name               VARCHAR(100)  NOT NULL,
  category           VARCHAR(60)   NOT NULL,
  short_description  VARCHAR(255)  NOT NULL DEFAULT '',
  description        TEXT          NULL,
  base_price         DECIMAL(10,2) NOT NULL,
  image              VARCHAR(255)  NOT NULL DEFAULT '',
  is_featured        TINYINT(1)    NOT NULL DEFAULT 0,
  is_active          TINYINT(1)    NOT NULL DEFAULT 1,
  created_at         TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_products_slug (slug),
  KEY idx_products_room (room_id, is_active),
  CONSTRAINT fk_products_room FOREIGN KEY (room_id)
    REFERENCES rooms (id) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- product_dimensions: 1-to-1 spec table. Metric values stored once;
-- the cm/in and kg/lb toggle is a display conversion (cm / 2.54).
-- ---------------------------------------------------------------------
CREATE TABLE product_dimensions (
  id           INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  product_id   INT UNSIGNED  NOT NULL,
  width_cm     DECIMAL(6,1)  NOT NULL,
  depth_cm     DECIMAL(6,1)  NOT NULL,
  height_cm    DECIMAL(6,1)  NOT NULL,
  weight_kg    DECIMAL(6,1)  NOT NULL,
  max_load_kg  DECIMAL(6,1)  NOT NULL,
  material     VARCHAR(160)  NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_dimensions_product (product_id),
  CONSTRAINT fk_dimensions_product FOREIGN KEY (product_id)
    REFERENCES products (id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- product_variants: finish/color swatches. Stock is tracked PER VARIANT,
-- so checkout deducts from here.
-- ---------------------------------------------------------------------
CREATE TABLE product_variants (
  id                   INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  product_id           INT UNSIGNED  NOT NULL,
  sku                  VARCHAR(40)   NOT NULL,
  finish_name          VARCHAR(60)   NOT NULL,
  color_hex            CHAR(7)       NOT NULL,
  price_delta          DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  stock_qty            INT UNSIGNED  NOT NULL DEFAULT 0,
  low_stock_threshold  INT UNSIGNED  NOT NULL DEFAULT 5,
  is_default           TINYINT(1)    NOT NULL DEFAULT 0,
  PRIMARY KEY (id),
  UNIQUE KEY uq_variants_sku (sku),
  KEY idx_variants_product (product_id),
  CONSTRAINT fk_variants_product FOREIGN KEY (product_id)
    REFERENCES products (id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- orders
-- ---------------------------------------------------------------------
CREATE TABLE orders (
  id               INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  order_number     VARCHAR(20)   NOT NULL,
  customer_name    VARCHAR(120)  NOT NULL,
  customer_email   VARCHAR(160)  NOT NULL,
  customer_phone   VARCHAR(30)   NULL,
  address_line     VARCHAR(200)  NOT NULL,
  city             VARCHAR(80)   NOT NULL,
  postal_code      VARCHAR(20)   NULL,
  country          VARCHAR(80)   NOT NULL DEFAULT 'Pakistan',
  subtotal         DECIMAL(10,2) NOT NULL,
  shipping_cost    DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  total            DECIMAL(10,2) NOT NULL,
  status           ENUM('pending','paid','shipped','delivered','cancelled')
                   NOT NULL DEFAULT 'pending',
  created_at       TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_orders_number (order_number),
  KEY idx_orders_email (customer_email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- order_items: name/price are snapshotted so history survives edits
-- ---------------------------------------------------------------------
CREATE TABLE order_items (
  id            INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  order_id      INT UNSIGNED  NOT NULL,
  product_id    INT UNSIGNED  NOT NULL,
  variant_id    INT UNSIGNED  NOT NULL,
  product_name  VARCHAR(100)  NOT NULL,
  finish_name   VARCHAR(60)   NOT NULL,
  unit_price    DECIMAL(10,2) NOT NULL,
  quantity      INT UNSIGNED  NOT NULL,
  line_total    DECIMAL(10,2) NOT NULL,
  PRIMARY KEY (id),
  KEY idx_items_order (order_id),
  CONSTRAINT fk_items_order FOREIGN KEY (order_id)
    REFERENCES orders (id) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_items_product FOREIGN KEY (product_id)
    REFERENCES products (id) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT fk_items_variant FOREIGN KEY (variant_id)
    REFERENCES product_variants (id) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Live stock indicator: In Stock / Low Stock / Out of Stock
-- ---------------------------------------------------------------------
CREATE VIEW variant_stock_status AS
SELECT
  v.id AS variant_id,
  v.product_id,
  v.stock_qty,
  CASE
    WHEN v.stock_qty = 0                        THEN 'out_of_stock'
    WHEN v.stock_qty <= v.low_stock_threshold   THEN 'low_stock'
    ELSE 'in_stock'
  END AS stock_status
FROM product_variants v;

-- =====================================================================
-- SAMPLE DATA
-- =====================================================================

INSERT INTO rooms (id, slug, name, tagline, hero_image, sort_order) VALUES
(1, 'living-room', 'Living Room', 'Soft shapes, calm light, room to unwind.',      'rooms/living-room.jpg', 1),
(2, 'bedroom',     'Bedroom',     'Quiet nights and slow mornings.',               'rooms/bedroom.jpg',     2),
(3, 'workspace',   'Workspace',   'Clear desks, clear minds.',                     'rooms/workspace.jpg',   3),
(4, 'dining',      'Dining',      'Long tables made for longer conversations.',    'rooms/dining.jpg',      4);

INSERT INTO products
(id, room_id, slug, name, category, short_description, description, base_price, image, is_featured) VALUES
(1,  1, 'lind-lounge-chair',    'LIND Lounge Chair',    'Chairs',
     'Low-slung lounge chair with a solid oak frame.',
     'A relaxed, wide-seated lounge chair with gently angled arms and a removable wool-blend cushion. The solid oak frame is oiled by hand.',
     349.00, 'products/lind-lounge-chair.jpg', 1),
(2,  1, 'kova-modular-shelf',   'KOVA Modular Shelf',   'Storage',
     'Open steel-frame shelving with oak veneer shelves.',
     'Five adjustable shelves on a slim powder-coated frame. Add more units side by side to build a wall of storage.',
     189.00, 'products/kova-modular-shelf.jpg', 1),
(3,  1, 'maro-3-seat-sofa',     'MARO 3-Seat Sofa',     'Sofas',
     'Deep three-seat sofa with washable covers.',
     'Generous seat depth, soft fibre-filled back cushions and covers made from recycled polyester that zip off for washing.',
     799.00, 'products/maro-sofa.jpg', 0),
(4,  1, 'tuva-coffee-table',    'TUVA Coffee Table',    'Tables',
     'Rounded solid ash coffee table.',
     'Softly rounded corners and a low profile. Finished with a water-based, matte lacquer.',
     139.00, 'products/tuva-coffee-table.jpg', 0),

(5,  2, 'natt-bed-frame',       'NATT Bed Frame',       'Beds',
     'Solid pine bed frame with birch slats (160x200 cm).',
     'A simple, sturdy frame with a gently sloped headboard. Includes sprung birch slats; mattress sold separately.',
     429.00, 'products/natt-bed-frame.jpg', 1),
(6,  2, 'elda-bedside-table',   'ELDA Bedside Table',   'Tables',
     'Compact bedside table with one drawer.',
     'Soft-close drawer and an open shelf below, sized to sit neatly beside a standard bed.',
     79.00,  'products/elda-bedside-table.jpg', 0),
(7,  2, 'skog-wardrobe',        'SKOG Wardrobe',        'Storage',
     'Two-door wardrobe with hanging rail and shelves.',
     'Tall wardrobe with an internal rail, three shelves and mirror-free doors for a clean look.',
     259.00, 'products/skog-wardrobe.jpg', 0),

(8,  3, 'sora-oak-desk',        'SORA Oak Desk',        'Desks',
     'Solid oak desk with a steel frame and cable tray.',
     'A 140 cm work surface in solid oak with rounded edges. The integrated cable tray keeps cables off the floor and out of sight.',
     379.00, 'products/sora-oak-desk.jpg', 1),
(9,  3, 'vidar-office-chair',   'VIDAR Office Chair',   'Chairs',
     'Ergonomic mesh-back office chair.',
     'Breathable mesh back, adjustable lumbar support and seat height, and a base made from recycled nylon.',
     219.00, 'products/vidar-office-chair.jpg', 0),
(10, 3, 'bris-storage-cabinet', 'BRIS Storage Cabinet', 'Storage',
     'Low cabinet with sliding doors for files and supplies.',
     'Sliding doors save space in small rooms. Two adjustable shelves fit A4 binders.',
     169.00, 'products/bris-cabinet.jpg', 0),

(11, 4, 'havn-dining-table',    'HAVN Dining Table',    'Tables',
     'Solid oak dining table for six.',
     'A generous 180 cm top with tapered legs. Seats six comfortably, eight at a squeeze.',
     649.00, 'products/havn-dining-table.jpg', 1),
(12, 4, 'strand-dining-chair',  'STRAND Dining Chair',  'Chairs',
     'Stackable beech dining chair.',
     'Curved backrest for all-day comfort. Stacks up to four high when not in use.',
     89.00,  'products/strand-dining-chair.jpg', 0),
(13, 4, 'aske-sideboard',       'ASKE Sideboard',       'Storage',
     'Low sideboard with three doors and a drawer.',
     'Room for tableware, linens and serving pieces. Doors close softly and the top is wide enough for a lamp and plants.',
     399.00, 'products/aske-sideboard.jpg', 0);

INSERT INTO product_dimensions
(product_id, width_cm, depth_cm, height_cm, weight_kg, max_load_kg, material) VALUES
(1,   72.0,  78.0,  84.0, 11.5, 120.0, 'Solid oak frame, wool-blend upholstery'),
(2,   80.0,  35.0, 180.0, 34.0,  80.0, 'Powder-coated steel, oak veneer'),
(3,  218.0,  92.0,  82.0, 48.0, 300.0, 'Beech frame, recycled polyester fabric'),
(4,  110.0,  60.0,  42.0, 16.0,  40.0, 'Solid ash, matte lacquer'),
(5,  168.0, 208.0,  95.0, 42.0, 400.0, 'Solid pine, birch slats'),
(6,   45.0,  38.0,  50.0,  9.0,  15.0, 'Particleboard, melamine foil'),
(7,  120.0,  58.0, 201.0, 62.0,  60.0, 'Particleboard, melamine foil'),
(8,  140.0,  70.0,  74.0, 28.0,  80.0, 'Solid oak top, powder-coated steel legs'),
(9,   64.0,  64.0, 105.0, 14.0, 110.0, 'Recycled nylon, polyester mesh, steel'),
(10,  90.0,  40.0, 110.0, 38.0,  70.0, 'Particleboard, paper foil, steel runners'),
(11, 180.0,  90.0,  74.0, 45.0, 150.0, 'Solid oak, clear matte lacquer'),
(12,  45.0,  52.0,  82.0,  5.5, 110.0, 'Solid beech, plywood seat'),
(13, 160.0,  42.0,  76.0, 40.0,  50.0, 'Oak veneer, particleboard, steel');

-- Stock mix is intentional so all three indicators can be tested:
--   in stock (> threshold), low stock (1..threshold), out of stock (0)
INSERT INTO product_variants
(product_id, sku, finish_name, color_hex, price_delta, stock_qty, low_stock_threshold, is_default) VALUES
(1,  'NH-LIND-OAK',  'Natural Oak',   '#C9A66B',   0.00, 24, 5, 1),
(1,  'NH-LIND-WAL',  'Walnut Stain',  '#5B3F2E',  30.00,  3, 5, 0),
(1,  'NH-LIND-BLK',  'Black Ash',     '#2B2B2B',  30.00,  0, 5, 0),

(2,  'NH-KOVA-WHT',  'White / Oak',   '#F2F0EB',   0.00, 40, 8, 1),
(2,  'NH-KOVA-BLK',  'Black / Oak',   '#262626',   0.00, 15, 8, 0),

(3,  'NH-MARO-GRY',  'Stone Grey',    '#B4B1AA',   0.00, 12, 4, 1),
(3,  'NH-MARO-GRN',  'Moss Green',    '#6F7D5C',  40.00,  2, 4, 0),
(3,  'NH-MARO-BEI',  'Oat Beige',     '#D9CDB8',   0.00,  9, 4, 0),

(4,  'NH-TUVA-ASH',  'Natural Ash',   '#D8C3A0',   0.00, 30, 6, 1),
(4,  'NH-TUVA-BLK',  'Black Ash',     '#2E2A27',  20.00,  5, 6, 0),

(5,  'NH-NATT-PIN',  'Natural Pine',  '#D9B77E',   0.00, 18, 4, 1),
(5,  'NH-NATT-WHT',  'White Wash',    '#EDE9E0',  25.00,  4, 4, 0),

(6,  'NH-ELDA-WHT',  'White',         '#F5F5F2',   0.00, 60,10, 1),
(6,  'NH-ELDA-OAK',  'Oak Effect',    '#C6A272',   0.00,  0,10, 0),

(7,  'NH-SKOG-WHT',  'White',         '#F5F5F2',   0.00, 14, 4, 1),
(7,  'NH-SKOG-GRY',  'Dark Grey',     '#4A4C4F',   0.00,  3, 4, 0),

(8,  'NH-SORA-OAK',  'Natural Oak',   '#C9A66B',   0.00, 20, 5, 1),
(8,  'NH-SORA-WAL',  'Walnut Stain',  '#5B3F2E',  45.00,  4, 5, 0),
(8,  'NH-SORA-WHT',  'White Oak',     '#E6DCC9',  25.00,  0, 5, 0),

(9,  'NH-VIDA-BLK',  'Black',         '#232323',   0.00, 35, 6, 1),
(9,  'NH-VIDA-GRY',  'Light Grey',    '#A9ABAD',   0.00,  6, 6, 0),

(10, 'NH-BRIS-WHT',  'White',         '#F2F2EF',   0.00, 22, 5, 1),
(10, 'NH-BRIS-GRN',  'Sage Green',    '#9BAA94',  15.00,  2, 5, 0),

(11, 'NH-HAVN-OAK',  'Natural Oak',   '#C9A66B',   0.00,  8, 3, 1),
(11, 'NH-HAVN-SMK',  'Smoked Oak',    '#6B5642',  60.00,  2, 3, 0),

(12, 'NH-STRA-BEE',  'Natural Beech', '#D6B887',   0.00,120,20, 1),
(12, 'NH-STRA-BLK',  'Black',         '#2A2A2A',   0.00, 18,20, 0),
(12, 'NH-STRA-WHT',  'White',         '#F1EFEA',   0.00,  0,20, 0),

(13, 'NH-ASKE-OAK',  'Oak Veneer',    '#C4A06D',   0.00, 10, 3, 1),
(13, 'NH-ASKE-BLK',  'Black Oak',     '#34302C',  35.00,  1, 3, 0);
