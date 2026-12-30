-- QLBH2 - Schema MySQL cho MVP (PHP + MySQL, chạy trên hosting chia sẻ)
-- Tham chiếu docs/feature-spec.md (bản Next.js trước đó) để giữ nguyên nghiệp vụ.

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS gifts (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(255) NOT NULL,
  points_required INT NOT NULL DEFAULT 0,
  stock_qty INT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  note VARCHAR(500) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS gift_redemptions (
  id INT AUTO_INCREMENT PRIMARY KEY,
  gift_id INT NOT NULL,
  customer_id INT NOT NULL,
  branch_id INT NULL,
  points_used INT NOT NULL,
  redeemed_by_id INT NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (gift_id) REFERENCES gifts(id),
  FOREIGN KEY (customer_id) REFERENCES customers(id),
  FOREIGN KEY (branch_id) REFERENCES branches(id) ON DELETE SET NULL,
  FOREIGN KEY (redeemed_by_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS product_batches (
  id INT AUTO_INCREMENT PRIMARY KEY,
  product_id INT NOT NULL,
  branch_id INT NOT NULL,
  lot_number VARCHAR(100) NOT NULL,
  expiry_date DATE NULL,
  quantity DECIMAL(12,3) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE,
  FOREIGN KEY (branch_id) REFERENCES branches(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS activity_logs (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NULL,
  user_name VARCHAR(255) NULL,
  action VARCHAR(100) NOT NULL,
  detail VARCHAR(500) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS store_settings (
  setting_key VARCHAR(100) NOT NULL PRIMARY KEY,
  setting_value TEXT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS tax_rates (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL,
  rate_percent DECIMAL(5,2) NOT NULL DEFAULT 0,
  type ENUM('OUTPUT','INPUT') NOT NULL DEFAULT 'OUTPUT',
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS cancel_reasons (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(150) NOT NULL,
  applies_to ENUM('CANCEL','RETURN','BOTH') NOT NULL DEFAULT 'BOTH',
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS order_sources (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS branches (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(255) NOT NULL,
  address VARCHAR(255) NULL,
  phone VARCHAR(50) NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS users (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(255) NOT NULL,
  email VARCHAR(255) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  role ENUM('ADMIN','MANAGER','CASHIER') NOT NULL DEFAULT 'CASHIER',
  branch_id INT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (branch_id) REFERENCES branches(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS categories (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(255) NOT NULL,
  parent_id INT NULL,
  FOREIGN KEY (parent_id) REFERENCES categories(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS brands (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(255) NOT NULL UNIQUE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS products (
  id INT AUTO_INCREMENT PRIMARY KEY,
  sku VARCHAR(100) NOT NULL UNIQUE,
  barcode VARCHAR(100) NULL UNIQUE,
  name VARCHAR(255) NOT NULL,
  description TEXT NULL,
  unit VARCHAR(50) NULL,
  cost_price DECIMAL(14,2) NOT NULL DEFAULT 0,
  sell_price DECIMAL(14,2) NOT NULL DEFAULT 0,
  category_id INT NULL,
  brand_id INT NULL,
  weight_grams INT NOT NULL DEFAULT 0,
  tax_rate_id INT NULL,
  has_warranty TINYINT(1) NOT NULL DEFAULT 0,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (category_id) REFERENCES categories(id) ON DELETE SET NULL,
  FOREIGN KEY (brand_id) REFERENCES brands(id) ON DELETE SET NULL,
  FOREIGN KEY (tax_rate_id) REFERENCES tax_rates(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Biến thể sản phẩm (màu, size...). Sản phẩm không có variant thì bán/nhập/tồn kho
-- vẫn dùng product_id trực tiếp với variant_id = NULL ở các bảng liên quan.
CREATE TABLE IF NOT EXISTS product_variants (
  id INT AUTO_INCREMENT PRIMARY KEY,
  product_id INT NOT NULL,
  sku VARCHAR(100) NOT NULL UNIQUE,
  barcode VARCHAR(100) NULL,
  name VARCHAR(255) NOT NULL, -- vd "Đỏ - L"
  cost_price DECIMAL(14,2) NOT NULL DEFAULT 0,
  sell_price DECIMAL(14,2) NOT NULL DEFAULT 0,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS inventory (
  id INT AUTO_INCREMENT PRIMARY KEY,
  branch_id INT NOT NULL,
  product_id INT NOT NULL,
  variant_id INT NULL,
  quantity DECIMAL(12,3) NOT NULL DEFAULT 0,
  min_stock INT NOT NULL DEFAULT 0,
  max_stock INT NULL,
  storage_location VARCHAR(100) NULL,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uniq_branch_product_variant (branch_id, product_id, variant_id),
  FOREIGN KEY (branch_id) REFERENCES branches(id) ON DELETE CASCADE,
  FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE,
  FOREIGN KEY (variant_id) REFERENCES product_variants(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS suppliers (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(255) NOT NULL,
  phone VARCHAR(50) NULL,
  address VARCHAR(255) NULL,
  debt DECIMAL(14,2) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS customer_groups (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(255) NOT NULL UNIQUE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS customers (
  id INT AUTO_INCREMENT PRIMARY KEY,
  code VARCHAR(50) NOT NULL UNIQUE,
  name VARCHAR(255) NOT NULL,
  phone VARCHAR(50) NULL UNIQUE,
  address VARCHAR(255) NULL,
  group_id INT NULL,
  debt DECIMAL(14,2) NOT NULL DEFAULT 0,
  loyalty_points INT NOT NULL DEFAULT 0,
  birthday DATE NULL,
  gender ENUM('MALE','FEMALE','OTHER') NULL,
  email VARCHAR(255) NULL,
  tax_code VARCHAR(50) NULL,
  website VARCHAR(255) NULL,
  description TEXT NULL,
  tags VARCHAR(255) NULL,
  assigned_staff_id INT NULL,
  default_payment_method ENUM('CASH','BANK_TRANSFER','CARD','QR_CODE') NULL,
  discount_percent DECIMAL(5,2) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (group_id) REFERENCES customer_groups(id) ON DELETE SET NULL,
  FOREIGN KEY (assigned_staff_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS customer_addresses (
  id INT AUTO_INCREMENT PRIMARY KEY,
  customer_id INT NOT NULL,
  recipient_name VARCHAR(255) NULL,
  phone VARCHAR(50) NULL,
  address VARCHAR(500) NOT NULL,
  is_default TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS customer_notes (
  id INT AUTO_INCREMENT PRIMARY KEY,
  customer_id INT NOT NULL,
  note TEXT NOT NULL,
  created_by_id INT NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE,
  FOREIGN KEY (created_by_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS customer_tiers (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL,
  min_spend DECIMAL(14,2) NOT NULL DEFAULT 0,
  discount_percent DECIMAL(5,2) NOT NULL DEFAULT 0,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS sales_channels (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL,
  type ENUM('SHOPEE','LAZADA','TIKTOK','FACEBOOK','WEBSITE','OTHER') NOT NULL DEFAULT 'OTHER',
  shop_name VARCHAR(150) NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  note TEXT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS orders (
  id INT AUTO_INCREMENT PRIMARY KEY,
  code VARCHAR(50) NOT NULL UNIQUE,
  branch_id INT NOT NULL,
  customer_id INT NULL,
  sold_by_id INT NOT NULL,
  channel_id INT NULL,
  source_id INT NULL,
  external_order_code VARCHAR(100) NULL,
  source ENUM('POS','ONLINE') NOT NULL DEFAULT 'POS',
  status ENUM('DRAFT','APPROVED','PACKED','SHIPPED','COMPLETED','CANCELLED') NOT NULL DEFAULT 'DRAFT',
  payment_status ENUM('UNPAID','PARTIAL','PAID') NOT NULL DEFAULT 'UNPAID',
  sub_total DECIMAL(14,2) NOT NULL DEFAULT 0,
  discount DECIMAL(14,2) NOT NULL DEFAULT 0,
  shipping_fee DECIMAL(14,2) NOT NULL DEFAULT 0,
  shipping_address VARCHAR(500) NULL,
  is_delivery TINYINT(1) NOT NULL DEFAULT 0,
  total_amount DECIMAL(14,2) NOT NULL DEFAULT 0,
  paid_amount DECIMAL(14,2) NOT NULL DEFAULT 0,
  note TEXT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (branch_id) REFERENCES branches(id),
  FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE SET NULL,
  FOREIGN KEY (sold_by_id) REFERENCES users(id),
  FOREIGN KEY (channel_id) REFERENCES sales_channels(id) ON DELETE SET NULL,
  FOREIGN KEY (source_id) REFERENCES order_sources(id) ON DELETE SET NULL,
  KEY idx_orders_branch_ngay (branch_id, created_at, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS order_items (
  id INT AUTO_INCREMENT PRIMARY KEY,
  order_id INT NOT NULL,
  product_id INT NOT NULL,
  variant_id INT NULL,
  quantity DECIMAL(12,3) NOT NULL,
  unit_price DECIMAL(14,2) NOT NULL,
  discount DECIMAL(14,2) NOT NULL DEFAULT 0,
  line_total DECIMAL(14,2) NOT NULL,
  cost_price DECIMAL(14,2) NULL,
  FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE,
  FOREIGN KEY (product_id) REFERENCES products(id),
  FOREIGN KEY (variant_id) REFERENCES product_variants(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS payments (
  id INT AUTO_INCREMENT PRIMARY KEY,
  order_id INT NOT NULL,
  method ENUM('CASH','BANK_TRANSFER','CARD','QR_CODE') NOT NULL,
  amount DECIMAL(14,2) NOT NULL,
  paid_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS customer_debt_entries (
  id INT AUTO_INCREMENT PRIMARY KEY,
  customer_id INT NOT NULL,
  order_id INT NULL,
  amount DECIMAL(14,2) NOT NULL,
  note VARCHAR(255) NULL,
  created_by_id INT NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE,
  FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE SET NULL,
  FOREIGN KEY (created_by_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS cashbook_entries (
  id INT AUTO_INCREMENT PRIMARY KEY,
  code VARCHAR(50) NOT NULL UNIQUE,
  branch_id INT NOT NULL,
  type ENUM('RECEIPT','PAYMENT') NOT NULL,
  amount DECIMAL(14,2) NOT NULL,
  reason VARCHAR(255) NOT NULL,
  payment_method ENUM('CASH','BANK_TRANSFER','CARD','QR_CODE') NOT NULL DEFAULT 'CASH',
  created_by_id INT NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (branch_id) REFERENCES branches(id),
  FOREIGN KEY (created_by_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS pos_shifts (
  id INT AUTO_INCREMENT PRIMARY KEY,
  branch_id INT NOT NULL,
  opened_by_id INT NOT NULL,
  opened_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  opening_cash DECIMAL(14,2) NOT NULL DEFAULT 0,
  status ENUM('OPEN','CLOSED') NOT NULL DEFAULT 'OPEN',
  closed_by_id INT NULL,
  closed_at DATETIME NULL,
  cash_receipts DECIMAL(14,2) NULL,
  cash_payments DECIMAL(14,2) NULL,
  expected_cash DECIMAL(14,2) NULL,
  counted_cash DECIMAL(14,2) NULL,
  difference DECIMAL(14,2) NULL,
  open_note VARCHAR(255) NULL,
  close_note VARCHAR(255) NULL,
  FOREIGN KEY (branch_id) REFERENCES branches(id),
  FOREIGN KEY (opened_by_id) REFERENCES users(id),
  FOREIGN KEY (closed_by_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE INDEX idx_pos_shifts_branch_status ON pos_shifts (branch_id, status);

CREATE TABLE IF NOT EXISTS order_returns (
  id INT AUTO_INCREMENT PRIMARY KEY,
  code VARCHAR(50) NOT NULL UNIQUE,
  order_id INT NOT NULL,
  customer_id INT NULL,
  reason VARCHAR(255) NULL,
  refund_amount DECIMAL(14,2) NOT NULL DEFAULT 0,
  status ENUM('RECEIVED','PENDING') NOT NULL DEFAULT 'RECEIVED',
  created_by_id INT NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (order_id) REFERENCES orders(id),
  FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE SET NULL,
  FOREIGN KEY (created_by_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS order_return_items (
  id INT AUTO_INCREMENT PRIMARY KEY,
  return_id INT NOT NULL,
  order_item_id INT NOT NULL,
  product_id INT NOT NULL,
  variant_id INT NULL,
  quantity DECIMAL(12,3) NOT NULL,
  unit_price DECIMAL(14,2) NOT NULL,
  line_total DECIMAL(14,2) NOT NULL,
  FOREIGN KEY (return_id) REFERENCES order_returns(id) ON DELETE CASCADE,
  FOREIGN KEY (order_item_id) REFERENCES order_items(id),
  FOREIGN KEY (product_id) REFERENCES products(id),
  FOREIGN KEY (variant_id) REFERENCES product_variants(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS stock_receipts (
  id INT AUTO_INCREMENT PRIMARY KEY,
  code VARCHAR(50) NOT NULL UNIQUE,
  branch_id INT NOT NULL,
  supplier_id INT NULL,
  created_by_id INT NOT NULL,
  invoice_date DATE NULL,
  reference_no VARCHAR(100) NULL,
  discount_amount DECIMAL(14,2) NOT NULL DEFAULT 0,
  extra_cost DECIMAL(14,2) NOT NULL DEFAULT 0,
  paid_amount DECIMAL(14,2) NOT NULL DEFAULT 0,
  total_amount DECIMAL(14,2) NOT NULL DEFAULT 0,
  note VARCHAR(255) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (branch_id) REFERENCES branches(id),
  FOREIGN KEY (supplier_id) REFERENCES suppliers(id) ON DELETE SET NULL,
  FOREIGN KEY (created_by_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS stock_receipt_items (
  id INT AUTO_INCREMENT PRIMARY KEY,
  receipt_id INT NOT NULL,
  product_id INT NOT NULL,
  variant_id INT NULL,
  quantity DECIMAL(12,3) NOT NULL,
  cost_price DECIMAL(14,2) NOT NULL,
  FOREIGN KEY (receipt_id) REFERENCES stock_receipts(id) ON DELETE CASCADE,
  FOREIGN KEY (product_id) REFERENCES products(id),
  FOREIGN KEY (variant_id) REFERENCES product_variants(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS stock_takes (
  id INT AUTO_INCREMENT PRIMARY KEY,
  code VARCHAR(50) NOT NULL UNIQUE,
  branch_id INT NOT NULL,
  created_by_id INT NOT NULL,
  status ENUM('DRAFT','BALANCED') NOT NULL DEFAULT 'DRAFT',
  balanced_by_id INT NULL,
  balanced_at DATETIME NULL,
  note VARCHAR(255) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (branch_id) REFERENCES branches(id),
  FOREIGN KEY (created_by_id) REFERENCES users(id),
  FOREIGN KEY (balanced_by_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
-- Lưu ý: bản cài mới dùng DEFAULT 'DRAFT' ở trên; khi migrate DB có dữ liệu cũ (đã áp dụng ngay
-- lúc tạo), cột status cần ALTER với DEFAULT 'BALANCED' để không đổi ý nghĩa dữ liệu lịch sử.

CREATE TABLE IF NOT EXISTS stock_take_items (
  id INT AUTO_INCREMENT PRIMARY KEY,
  take_id INT NOT NULL,
  product_id INT NOT NULL,
  variant_id INT NULL,
  system_qty DECIMAL(12,3) NOT NULL,
  counted_qty DECIMAL(12,3) NOT NULL,
  FOREIGN KEY (take_id) REFERENCES stock_takes(id) ON DELETE CASCADE,
  FOREIGN KEY (product_id) REFERENCES products(id),
  FOREIGN KEY (variant_id) REFERENCES product_variants(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS stock_transfers (
  id INT AUTO_INCREMENT PRIMARY KEY,
  code VARCHAR(50) NOT NULL UNIQUE,
  from_branch_id INT NOT NULL,
  to_branch_id INT NOT NULL,
  created_by_id INT NOT NULL,
  status ENUM('IN_TRANSIT','COMPLETED','CANCELLED') NOT NULL DEFAULT 'IN_TRANSIT',
  received_by_id INT NULL,
  received_at DATETIME NULL,
  note VARCHAR(255) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (from_branch_id) REFERENCES branches(id),
  FOREIGN KEY (to_branch_id) REFERENCES branches(id),
  FOREIGN KEY (created_by_id) REFERENCES users(id),
  FOREIGN KEY (received_by_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS stock_transfer_items (
  id INT AUTO_INCREMENT PRIMARY KEY,
  transfer_id INT NOT NULL,
  product_id INT NOT NULL,
  variant_id INT NULL,
  quantity DECIMAL(12,3) NOT NULL,
  FOREIGN KEY (transfer_id) REFERENCES stock_transfers(id) ON DELETE CASCADE,
  FOREIGN KEY (product_id) REFERENCES products(id),
  FOREIGN KEY (variant_id) REFERENCES product_variants(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ===== Khuyến mại / Mã giảm giá =====
CREATE TABLE IF NOT EXISTS coupons (
  id INT AUTO_INCREMENT PRIMARY KEY,
  code VARCHAR(50) NOT NULL UNIQUE,
  discount_type ENUM('PERCENT','AMOUNT') NOT NULL DEFAULT 'AMOUNT',
  discount_value DECIMAL(14,2) NOT NULL DEFAULT 0,
  min_order_amount DECIMAL(14,2) NOT NULL DEFAULT 0,
  max_uses INT NULL,
  used_count INT NOT NULL DEFAULT 0,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  start_date DATE NULL,
  end_date DATE NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

ALTER TABLE orders ADD COLUMN coupon_code VARCHAR(50) NULL;

-- ===== Bảo hành =====
CREATE TABLE IF NOT EXISTS warranty_policies (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(255) NOT NULL,
  duration_months INT NOT NULL DEFAULT 12,
  note VARCHAR(255) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS warranty_cards (
  id INT AUTO_INCREMENT PRIMARY KEY,
  code VARCHAR(50) NOT NULL UNIQUE,
  order_item_id INT NOT NULL,
  product_id INT NOT NULL,
  customer_id INT NULL,
  policy_id INT NULL,
  start_date DATE NOT NULL,
  end_date DATE NOT NULL,
  created_by_id INT NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (order_item_id) REFERENCES order_items(id),
  FOREIGN KEY (product_id) REFERENCES products(id),
  FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE SET NULL,
  FOREIGN KEY (policy_id) REFERENCES warranty_policies(id) ON DELETE SET NULL,
  FOREIGN KEY (created_by_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS warranty_claims (
  id INT AUTO_INCREMENT PRIMARY KEY,
  code VARCHAR(50) NOT NULL UNIQUE,
  warranty_card_id INT NOT NULL,
  issue_description VARCHAR(500) NOT NULL,
  status ENUM('PENDING','PROCESSING','DONE','REJECTED') NOT NULL DEFAULT 'PENDING',
  note VARCHAR(500) NULL,
  created_by_id INT NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  resolved_at DATETIME NULL,
  FOREIGN KEY (warranty_card_id) REFERENCES warranty_cards(id),
  FOREIGN KEY (created_by_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ===== Vận chuyển (theo dõi nội bộ, không gọi API hãng vận chuyển thật) =====
CREATE TABLE IF NOT EXISTS shipments (
  id INT AUTO_INCREMENT PRIMARY KEY,
  order_id INT NOT NULL,
  tracking_code VARCHAR(100) NULL,
  carrier_name VARCHAR(100) NULL,
  recipient_name VARCHAR(255) NULL,
  recipient_phone VARCHAR(50) NULL,
  status ENUM('PENDING','PICKED_UP','IN_TRANSIT','DELIVERED','FAILED','RETURNED') NOT NULL DEFAULT 'PENDING',
  shipping_fee DECIMAL(14,2) NOT NULL DEFAULT 0,
  cod_amount DECIMAL(14,2) NOT NULL DEFAULT 0,
  note VARCHAR(255) NULL,
  created_by_id INT NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (order_id) REFERENCES orders(id),
  FOREIGN KEY (created_by_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ===== Marketing (lưu chiến dịch, KHÔNG gửi SMS/Email thật — cần cấu hình gateway riêng) =====
CREATE TABLE IF NOT EXISTS campaigns (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(255) NOT NULL,
  channel ENUM('SMS','EMAIL','OTHER') NOT NULL DEFAULT 'SMS',
  message VARCHAR(1000) NOT NULL,
  target_group_id INT NULL,
  status ENUM('DRAFT','SENT') NOT NULL DEFAULT 'DRAFT',
  created_by_id INT NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (target_group_id) REFERENCES customer_groups(id) ON DELETE SET NULL,
  FOREIGN KEY (created_by_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ===== Đặt hàng nhập (trước khi nhập kho thực tế) =====
CREATE TABLE IF NOT EXISTS supplier_returns (
  id INT AUTO_INCREMENT PRIMARY KEY,
  code VARCHAR(50) NOT NULL UNIQUE,
  supplier_id INT NOT NULL,
  branch_id INT NOT NULL,
  receipt_id INT NULL,
  reason VARCHAR(255) NULL,
  refund_amount DECIMAL(14,2) NOT NULL DEFAULT 0,
  created_by_id INT NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (supplier_id) REFERENCES suppliers(id),
  FOREIGN KEY (branch_id) REFERENCES branches(id),
  FOREIGN KEY (receipt_id) REFERENCES stock_receipts(id) ON DELETE SET NULL,
  FOREIGN KEY (created_by_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS supplier_return_items (
  id INT AUTO_INCREMENT PRIMARY KEY,
  return_id INT NOT NULL,
  product_id INT NOT NULL,
  variant_id INT NULL,
  quantity DECIMAL(12,3) NOT NULL,
  unit_price DECIMAL(14,2) NOT NULL,
  line_total DECIMAL(14,2) NOT NULL,
  FOREIGN KEY (return_id) REFERENCES supplier_returns(id) ON DELETE CASCADE,
  FOREIGN KEY (product_id) REFERENCES products(id),
  FOREIGN KEY (variant_id) REFERENCES product_variants(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS purchase_orders (
  id INT AUTO_INCREMENT PRIMARY KEY,
  code VARCHAR(50) NOT NULL UNIQUE,
  supplier_id INT NULL,
  branch_id INT NOT NULL,
  created_by_id INT NOT NULL,
  assigned_staff_id INT NULL,
  expected_delivery_date DATE NULL,
  reference_no VARCHAR(100) NULL,
  status ENUM('PENDING','RECEIVED','CANCELLED') NOT NULL DEFAULT 'PENDING',
  note VARCHAR(255) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (supplier_id) REFERENCES suppliers(id) ON DELETE SET NULL,
  FOREIGN KEY (branch_id) REFERENCES branches(id),
  FOREIGN KEY (created_by_id) REFERENCES users(id),
  FOREIGN KEY (assigned_staff_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS purchase_order_items (
  id INT AUTO_INCREMENT PRIMARY KEY,
  po_id INT NOT NULL,
  product_id INT NOT NULL,
  variant_id INT NULL,
  quantity DECIMAL(12,3) NOT NULL,
  cost_price DECIMAL(14,2) NOT NULL,
  FOREIGN KEY (po_id) REFERENCES purchase_orders(id) ON DELETE CASCADE,
  FOREIGN KEY (product_id) REFERENCES products(id),
  FOREIGN KEY (variant_id) REFERENCES product_variants(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

ALTER TABLE stock_receipts ADD COLUMN purchase_order_id INT NULL,
  ADD CONSTRAINT fk_receipt_po FOREIGN KEY (purchase_order_id) REFERENCES purchase_orders(id) ON DELETE SET NULL;

-- ===== Điều chỉnh giá vốn =====
CREATE TABLE IF NOT EXISTS price_adjustments (
  id INT AUTO_INCREMENT PRIMARY KEY,
  product_id INT NOT NULL,
  variant_id INT NULL,
  old_cost_price DECIMAL(14,2) NOT NULL,
  new_cost_price DECIMAL(14,2) NOT NULL,
  reason VARCHAR(255) NULL,
  created_by_id INT NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (product_id) REFERENCES products(id),
  FOREIGN KEY (variant_id) REFERENCES product_variants(id),
  FOREIGN KEY (created_by_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ===== Tags =====
ALTER TABLE products ADD COLUMN tags VARCHAR(255) NULL;
ALTER TABLE orders ADD COLUMN tags VARCHAR(255) NULL;

-- ===== Nhiều ảnh sản phẩm =====
CREATE TABLE IF NOT EXISTS product_images (
  id INT AUTO_INCREMENT PRIMARY KEY,
  product_id INT NOT NULL,
  filename VARCHAR(255) NOT NULL,
  sort_order INT NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ===== Lịch sử thay đổi trạng thái đơn hàng (audit log) =====
CREATE TABLE IF NOT EXISTS order_status_history (
  id INT AUTO_INCREMENT PRIMARY KEY,
  order_id INT NOT NULL,
  from_status VARCHAR(20) NULL,
  to_status VARCHAR(20) NOT NULL,
  note VARCHAR(255) NULL,
  changed_by_id INT NOT NULL,
  changed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE,
  FOREIGN KEY (changed_by_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ===== Đối soát COD =====
ALTER TABLE shipments ADD COLUMN reconciled_at DATETIME NULL;
ALTER TABLE shipments ADD COLUMN fee_payer ENUM('CUSTOMER','SHOP') NOT NULL DEFAULT 'CUSTOMER';
ALTER TABLE products ADD COLUMN warranty_policy_id INT NULL, ADD FOREIGN KEY (warranty_policy_id) REFERENCES warranty_policies(id) ON DELETE SET NULL;
ALTER TABLE cashbook_entries ADD COLUMN order_id INT NULL, ADD COLUMN receipt_id INT NULL, ADD COLUMN auto_generated TINYINT(1) NOT NULL DEFAULT 0;

-- ===== Quản lý khuyến mại (chương trình tự động, khác mã coupon) =====
CREATE TABLE IF NOT EXISTS promotions (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(255) NOT NULL,
  min_order_amount DECIMAL(14,2) NOT NULL DEFAULT 0,
  discount_percent DECIMAL(5,2) NOT NULL DEFAULT 0,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  start_date DATE NULL,
  end_date DATE NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

ALTER TABLE orders ADD COLUMN promotion_id INT NULL,
  ADD CONSTRAINT fk_orders_promotion FOREIGN KEY (promotion_id) REFERENCES promotions(id) ON DELETE SET NULL;

-- ===== Phân loại sản phẩm: thường / dịch vụ / combo =====
ALTER TABLE products ADD COLUMN product_type ENUM('PRODUCT','SERVICE','COMBO') NOT NULL DEFAULT 'PRODUCT';

CREATE TABLE IF NOT EXISTS combo_items (
  id INT AUTO_INCREMENT PRIMARY KEY,
  combo_product_id INT NOT NULL,
  component_product_id INT NOT NULL,
  quantity DECIMAL(12,3) NOT NULL DEFAULT 1,
  FOREIGN KEY (combo_product_id) REFERENCES products(id) ON DELETE CASCADE,
  FOREIGN KEY (component_product_id) REFERENCES products(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ===== Nhiều bảng giá theo chính sách (gắn với nhóm khách hàng) =====
CREATE TABLE IF NOT EXISTS price_lists (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(255) NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS product_prices (
  id INT AUTO_INCREMENT PRIMARY KEY,
  price_list_id INT NOT NULL,
  product_id INT NOT NULL,
  variant_id INT NULL,
  price DECIMAL(14,2) NOT NULL,
  FOREIGN KEY (price_list_id) REFERENCES price_lists(id) ON DELETE CASCADE,
  FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE,
  FOREIGN KEY (variant_id) REFERENCES product_variants(id) ON DELETE CASCADE,
  UNIQUE KEY uniq_pricelist_product_variant (price_list_id, product_id, variant_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

ALTER TABLE customer_groups ADD COLUMN price_list_id INT NULL,
  ADD CONSTRAINT fk_customer_groups_price_list FOREIGN KEY (price_list_id) REFERENCES price_lists(id) ON DELETE SET NULL;
ALTER TABLE customer_groups ADD COLUMN code VARCHAR(50) NULL UNIQUE, ADD COLUMN description VARCHAR(255) NULL;

-- Dữ liệu khởi tạo
INSERT INTO branches (id, name) VALUES (1, 'Chi nhánh chính')
  ON DUPLICATE KEY UPDATE name = name;

INSERT INTO customer_groups (name) VALUES ('Bán lẻ')
  ON DUPLICATE KEY UPDATE name = name;

-- Hỗ trợ bán/nhập/chuyển/kiểm hàng theo số lượng lẻ (hàng cân như thịt/rau, vd 0.35kg) —
-- đổi toàn bộ cột số lượng giao dịch từ INT sang DECIMAL(12,3). Ngưỡng tồn tối thiểu/tối đa
-- (min_stock/max_stock) giữ nguyên INT vì so sánh với DECIMAL vẫn đúng bình thường.
ALTER TABLE product_batches MODIFY COLUMN quantity DECIMAL(12,3) NOT NULL DEFAULT 0;
ALTER TABLE inventory MODIFY COLUMN quantity DECIMAL(12,3) NOT NULL DEFAULT 0;
ALTER TABLE order_items MODIFY COLUMN quantity DECIMAL(12,3) NOT NULL;
ALTER TABLE order_return_items MODIFY COLUMN quantity DECIMAL(12,3) NOT NULL;
ALTER TABLE stock_receipt_items MODIFY COLUMN quantity DECIMAL(12,3) NOT NULL;
ALTER TABLE stock_take_items MODIFY COLUMN counted_qty DECIMAL(12,3) NOT NULL;
ALTER TABLE stock_take_items MODIFY COLUMN system_qty DECIMAL(12,3) NOT NULL;
ALTER TABLE stock_transfer_items MODIFY COLUMN quantity DECIMAL(12,3) NOT NULL;
ALTER TABLE supplier_return_items MODIFY COLUMN quantity DECIMAL(12,3) NOT NULL;
ALTER TABLE purchase_order_items MODIFY COLUMN quantity DECIMAL(12,3) NOT NULL;
ALTER TABLE combo_items MODIFY COLUMN quantity DECIMAL(12,3) NOT NULL DEFAULT 1;

-- Tài khoản admin: chạy seed.php một lần sau khi import schema này để tạo
-- admin@qlbh2.local / Admin@123 với mật khẩu băm đúng chuẩn (rồi xóa seed.php).

-- ===== MULTI-TENANT =====
-- Cho phép nhiều công ty/cửa hàng dùng chung 1 database, dữ liệu tách biệt hoàn toàn theo
-- tenant_id. Chỉ thêm tenant_id vào các bảng "gốc" (danh mục/cấu hình cấp công ty, không có
-- branch_id) — các bảng nghiệp vụ theo chi nhánh (orders, inventory, stock_*...) và bảng con
-- (order_items, stock_receipt_items...) KHÔNG cần tenant_id riêng vì đã tự cách ly qua JOIN
-- với branches/orders (đã lọc đúng tenant) hoặc qua branch_id (chỉ thuộc về đúng 1 tenant).
-- Trên DB đã có dữ liệu, dùng fix_multitenant_migrate.php (xem README) thay vì chạy tay các
-- lệnh dưới đây, vì cần DROP INDEX theo tên thật đang tồn tại và có thể khác giữa các bản cài.

CREATE TABLE IF NOT EXISTS tenants (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(255) NOT NULL,
  owner_email VARCHAR(255) NULL,
  plan ENUM('TRIAL','PAID') NOT NULL DEFAULT 'TRIAL',
  trial_ends_at DATETIME NULL,
  trial_reminder_sent_at DATETIME NULL,
  last_weekly_report_at DATETIME NULL,
  -- Han goi PAID (NULL = khong gioi han, dung cho tenant #1 va cac truong hop nang cap thu cong
  -- truoc khi co tinh nang nay - khong tu dong ap han cho ho). Tenant nang cap qua VNPay se duoc
  -- dat gia tri nay va bi kiem tra het han giong TRIAL.
  paid_until DATETIME NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Link thanh toan VNPay - chu he thong tao 1 dong PENDING voi so tien da thong nhat rieng voi
-- tung khach (gia QLBH-CLOUD hien tu van theo quy mo, khong co bang gia co dinh), gui link
-- pay.php?order=... cho khach. VNPay redirect ve vnpay_return.php sau khi thanh toan xong.
-- Ten "subscription_payments" (khong phai "payments") vi bang "payments" da ton tai san - dung
-- de ghi nhan thanh toan cua don hang POS (orders), khac hoan toan muc dich voi bang nay.
CREATE TABLE IF NOT EXISTS subscription_payments (
  id INT AUTO_INCREMENT PRIMARY KEY,
  tenant_id INT NOT NULL,
  order_code VARCHAR(40) NOT NULL UNIQUE,
  amount INT NOT NULL,
  months INT NOT NULL DEFAULT 12,
  status ENUM('PENDING','SUCCESS','FAILED') NOT NULL DEFAULT 'PENDING',
  vnp_transaction_no VARCHAR(50) NULL,
  note VARCHAR(255) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  paid_at DATETIME NULL,
  FOREIGN KEY (tenant_id) REFERENCES tenants(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

ALTER TABLE branches ADD COLUMN tenant_id INT NOT NULL DEFAULT 1, ADD CONSTRAINT fk_branches_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id);
ALTER TABLE users ADD COLUMN tenant_id INT NOT NULL DEFAULT 1, ADD CONSTRAINT fk_users_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id);
ALTER TABLE categories ADD COLUMN tenant_id INT NOT NULL DEFAULT 1, ADD CONSTRAINT fk_categories_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id);
ALTER TABLE suppliers ADD COLUMN tenant_id INT NOT NULL DEFAULT 1, ADD CONSTRAINT fk_suppliers_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id);
ALTER TABLE customer_tiers ADD COLUMN tenant_id INT NOT NULL DEFAULT 1, ADD CONSTRAINT fk_customer_tiers_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id);
ALTER TABLE campaigns ADD COLUMN tenant_id INT NOT NULL DEFAULT 1, ADD CONSTRAINT fk_campaigns_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id);
ALTER TABLE promotions ADD COLUMN tenant_id INT NOT NULL DEFAULT 1, ADD CONSTRAINT fk_promotions_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id);
ALTER TABLE warranty_policies ADD COLUMN tenant_id INT NOT NULL DEFAULT 1, ADD CONSTRAINT fk_warranty_policies_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id);
ALTER TABLE tax_rates ADD COLUMN tenant_id INT NOT NULL DEFAULT 1, ADD CONSTRAINT fk_tax_rates_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id);
ALTER TABLE cancel_reasons ADD COLUMN tenant_id INT NOT NULL DEFAULT 1, ADD CONSTRAINT fk_cancel_reasons_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id);
ALTER TABLE order_sources ADD COLUMN tenant_id INT NOT NULL DEFAULT 1, ADD CONSTRAINT fk_order_sources_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id);
ALTER TABLE sales_channels ADD COLUMN tenant_id INT NOT NULL DEFAULT 1, ADD CONSTRAINT fk_sales_channels_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id);
ALTER TABLE gifts ADD COLUMN tenant_id INT NOT NULL DEFAULT 1, ADD CONSTRAINT fk_gifts_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id);
ALTER TABLE price_lists ADD COLUMN tenant_id INT NOT NULL DEFAULT 1, ADD CONSTRAINT fk_price_lists_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id);
ALTER TABLE activity_logs ADD COLUMN tenant_id INT NULL, ADD CONSTRAINT fk_activity_logs_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id);

-- Bảng có UNIQUE toàn cục cần đổi thành UNIQUE theo (tenant_id, cột) để 2 tenant khác nhau
-- vẫn dùng được cùng 1 SKU/mã/tên (rất hay gặp trong thực tế).
ALTER TABLE products DROP INDEX sku, DROP INDEX barcode,
  ADD COLUMN tenant_id INT NOT NULL DEFAULT 1, ADD CONSTRAINT fk_products_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id),
  ADD UNIQUE KEY uniq_products_tenant_sku (tenant_id, sku), ADD UNIQUE KEY uniq_products_tenant_barcode (tenant_id, barcode);
ALTER TABLE product_variants DROP INDEX sku,
  ADD COLUMN tenant_id INT NOT NULL DEFAULT 1, ADD CONSTRAINT fk_variants_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id),
  ADD UNIQUE KEY uniq_variants_tenant_sku (tenant_id, sku);
ALTER TABLE brands DROP INDEX name,
  ADD COLUMN tenant_id INT NOT NULL DEFAULT 1, ADD CONSTRAINT fk_brands_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id),
  ADD UNIQUE KEY uniq_brands_tenant_name (tenant_id, name);
ALTER TABLE customers DROP INDEX phone, DROP INDEX code,
  ADD COLUMN tenant_id INT NOT NULL DEFAULT 1, ADD CONSTRAINT fk_customers_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id),
  ADD UNIQUE KEY uniq_customers_tenant_phone (tenant_id, phone), ADD UNIQUE KEY uniq_customers_tenant_code (tenant_id, code);
ALTER TABLE customer_groups DROP INDEX name, DROP INDEX code,
  ADD COLUMN tenant_id INT NOT NULL DEFAULT 1, ADD CONSTRAINT fk_customer_groups_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id),
  ADD UNIQUE KEY uniq_cg_tenant_name (tenant_id, name), ADD UNIQUE KEY uniq_cg_tenant_code (tenant_id, code);
ALTER TABLE coupons DROP INDEX code,
  ADD COLUMN tenant_id INT NOT NULL DEFAULT 1, ADD CONSTRAINT fk_coupons_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id),
  ADD UNIQUE KEY uniq_coupons_tenant_code (tenant_id, code);

-- store_settings trước đây PRIMARY KEY (setting_key) dùng chung 1 bộ cấu hình cho cả hệ
-- thống — đổi sang PRIMARY KEY (tenant_id, setting_key) để mỗi tenant có cấu hình riêng.
ALTER TABLE store_settings ADD COLUMN tenant_id INT NOT NULL DEFAULT 1;
ALTER TABLE store_settings DROP PRIMARY KEY, ADD PRIMARY KEY (tenant_id, setting_key);
ALTER TABLE store_settings ADD CONSTRAINT fk_store_settings_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id);

INSERT INTO tenants (id, name, plan, is_active) VALUES (1, 'KT-SOFT (chủ sở hữu)', 'PAID', 1)
  ON DUPLICATE KEY UPDATE name = name;

-- ===== Yêu cầu gia hạn (khách tự gửi từ trong app khi sắp/đã hết hạn dùng thử) =====
CREATE TABLE IF NOT EXISTS renewal_requests (
  id INT AUTO_INCREMENT PRIMARY KEY,
  tenant_id INT NOT NULL,
  contact_name VARCHAR(255) NOT NULL,
  contact_phone VARCHAR(50) NOT NULL,
  message VARCHAR(1000) NULL,
  status ENUM('PENDING','DONE') NOT NULL DEFAULT 'PENDING',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (tenant_id) REFERENCES tenants(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ===== Nhan su: cham cong + tinh luong (theo mau QLBH-SOFT) =====
ALTER TABLE users ADD COLUMN hourly_wage DECIMAL(14,2) NOT NULL DEFAULT 0,
  ADD COLUMN commission_percent DECIMAL(5,2) NOT NULL DEFAULT 0;

CREATE TABLE IF NOT EXISTS attendance (
  id INT AUTO_INCREMENT PRIMARY KEY,
  tenant_id INT NOT NULL,
  user_id INT NOT NULL,
  work_date DATE NOT NULL,
  time_in TIME NULL,
  time_out TIME NULL,
  note VARCHAR(255) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uniq_attendance_user_date (user_id, work_date),
  FOREIGN KEY (tenant_id) REFERENCES tenants(id),
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ===== Quen mat khau: token dat lai qua email =====
CREATE TABLE IF NOT EXISTS password_resets (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  token VARCHAR(64) NOT NULL UNIQUE,
  expires_at DATETIME NOT NULL,
  used TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Khoa brute-force theo IP + hanh dong (login/forgot_password) - luu DB thay vi session de
-- khong the bypass bang cach xoa cookie/mo session moi (session lock cu bi vo hieu theo cach do).
CREATE TABLE IF NOT EXISTS login_attempts (
  ip_addr VARCHAR(45) NOT NULL,
  action VARCHAR(20) NOT NULL,
  attempt_count INT NOT NULL DEFAULT 0,
  locked_until DATETIME NULL,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (ip_addr, action)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS work_schedules (
  id INT AUTO_INCREMENT PRIMARY KEY,
  tenant_id INT NOT NULL,
  user_id INT NOT NULL,
  work_date DATE NOT NULL,
  shift VARCHAR(100) NOT NULL,
  note VARCHAR(255) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (tenant_id) REFERENCES tenants(id),
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Ghi lai dong don hang da lay bao nhieu tu lo hang nao (FEFO) de huy don / tra hang hoan dung lo
CREATE TABLE IF NOT EXISTS order_item_batches (
  id INT AUTO_INCREMENT PRIMARY KEY,
  order_item_id INT NOT NULL,
  batch_id INT NOT NULL,
  quantity DECIMAL(12,3) NOT NULL,
  FOREIGN KEY (order_item_id) REFERENCES order_items(id) ON DELETE CASCADE,
  FOREIGN KEY (batch_id) REFERENCES product_batches(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Giao dich ngan hang (bien dong so du) de tu doi soat chuyen khoan + nhac thanh toan don online
CREATE TABLE IF NOT EXISTS bank_transactions (
  id INT AUTO_INCREMENT PRIMARY KEY,
  tenant_id INT NOT NULL,
  provider VARCHAR(30) NOT NULL DEFAULT 'generic',
  tx_id VARCHAR(80) NOT NULL,
  amount DECIMAL(14,2) NOT NULL,
  content VARCHAR(500) NULL,
  account_number VARCHAR(40) NULL,
  tx_time DATETIME NOT NULL,
  status ENUM('MATCHED','POS_REF','POS_DONE','UNMATCHED','IGNORED') NOT NULL DEFAULT 'UNMATCHED',
  order_id INT NULL,
  applied_amount DECIMAL(14,2) NOT NULL DEFAULT 0,
  pos_ref VARCHAR(12) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uniq_bank_tx (tenant_id, provider, tx_id),
  KEY idx_bank_posref (tenant_id, pos_ref),
  FOREIGN KEY (tenant_id) REFERENCES tenants(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS payment_reminders (
  order_id INT NOT NULL PRIMARY KEY,
  reminded_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  channel VARCHAR(20) NOT NULL DEFAULT 'EMAIL',
  FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Hang doi email: gui sau khi tra trang, tu thu lai khi SMTP loi
CREATE TABLE IF NOT EXISTS mail_queue (
  id INT AUTO_INCREMENT PRIMARY KEY,
  to_email VARCHAR(190) NOT NULL,
  subject VARCHAR(300) NOT NULL,
  body MEDIUMTEXT NOT NULL,
  reply_to VARCHAR(190) NULL,
  status ENUM('PENDING','SENT','FAILED') NOT NULL DEFAULT 'PENDING',
  attempts INT NOT NULL DEFAULT 0,
  next_try DATETIME NOT NULL,
  sent_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_mail_pending (status, next_try)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ===== Quy trinh tap hoa: lo/han tu phieu nhap, xuat huy, han tra NCC, danh gia NCC, chu rut tien =====
ALTER TABLE product_batches ADD COLUMN receipt_id INT NULL;
ALTER TABLE stock_receipts ADD COLUMN due_date DATE NULL;
ALTER TABLE cashbook_entries ADD COLUMN category VARCHAR(20) NULL;
ALTER TABLE suppliers ADD COLUMN category VARCHAR(100) NULL;

CREATE TABLE IF NOT EXISTS stock_write_offs (
  id INT AUTO_INCREMENT PRIMARY KEY,
  tenant_id INT NOT NULL,
  code VARCHAR(50) NOT NULL,
  branch_id INT NOT NULL,
  product_id INT NOT NULL,
  variant_id INT NULL,
  batch_id INT NULL,
  quantity DECIMAL(12,3) NOT NULL,
  cost_price DECIMAL(14,2) NOT NULL DEFAULT 0,
  reason ENUM('EXPIRED','DAMAGED','LOST','OTHER') NOT NULL DEFAULT 'OTHER',
  note VARCHAR(255) NULL,
  created_by_id INT NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uniq_writeoff_code (code),
  KEY idx_writeoff_tenant (tenant_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS supplier_reviews (
  id INT AUTO_INCREMENT PRIMARY KEY,
  tenant_id INT NOT NULL,
  supplier_id INT NOT NULL,
  kind ENUM('LATE','DEFECT','PRICE_UP','GOOD','OTHER') NOT NULL DEFAULT 'OTHER',
  note VARCHAR(255) NULL,
  created_by_id INT NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_review_supplier (supplier_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

ALTER TABLE suppliers ADD COLUMN tax_code VARCHAR(20) NULL;

-- ===== Chi phi kinh doanh (tinh TNCN theo thu nhap), khoa so =====
ALTER TABLE cashbook_entries ADD COLUMN expense_group VARCHAR(20) NULL;
ALTER TABLE cashbook_entries ADD COLUMN deductible TINYINT NULL;
ALTER TABLE cashbook_entries ADD COLUMN has_document TINYINT NOT NULL DEFAULT 0;

-- ===== So theo doi nghia vu thue khac S3a-HKD =====
CREATE TABLE IF NOT EXISTS other_tax_entries (
  id INT AUTO_INCREMENT PRIMARY KEY,
  tenant_id INT NOT NULL,
  entry_date DATE NOT NULL,
  tax_type VARCHAR(30) NOT NULL,
  description VARCHAR(255) NOT NULL,
  tax_base DECIMAL(16,2) NOT NULL DEFAULT 0,
  amount_payable DECIMAL(16,2) NOT NULL DEFAULT 0,
  amount_paid DECIMAL(16,2) NOT NULL DEFAULT 0,
  created_by_id INT NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_other_tax_tenant (tenant_id, entry_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ===== Tai san co dinh, phan bo chi phi tra truoc / doanh thu nhan truoc, kiem ke quy =====
CREATE TABLE IF NOT EXISTS fixed_assets (
  id INT AUTO_INCREMENT PRIMARY KEY,
  tenant_id INT NOT NULL,
  code VARCHAR(30) NOT NULL,
  name VARCHAR(255) NOT NULL,
  acquired_date DATE NOT NULL,
  in_service_date DATE NOT NULL,
  cost DECIMAL(16,2) NOT NULL,
  salvage DECIMAL(16,2) NOT NULL DEFAULT 0,
  life_months INT NOT NULL,
  disposed_date DATE NULL,
  disposal_amount DECIMAL(16,2) NULL,
  note VARCHAR(255) NULL,
  created_by_id INT NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_fixed_asset_code (tenant_id, code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS allocation_items (
  id INT AUTO_INCREMENT PRIMARY KEY,
  tenant_id INT NOT NULL,
  kind ENUM('PREPAID','DEFERRED') NOT NULL,
  name VARCHAR(255) NOT NULL,
  total DECIMAL(16,2) NOT NULL,
  start_month CHAR(7) NOT NULL,
  months INT NOT NULL,
  note VARCHAR(255) NULL,
  created_by_id INT NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_alloc_tenant (tenant_id, kind)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS allocation_entries (
  id INT AUTO_INCREMENT PRIMARY KEY,
  tenant_id INT NOT NULL,
  source ENUM('ASSET','ITEM') NOT NULL,
  source_id INT NOT NULL,
  period CHAR(7) NOT NULL,
  amount DECIMAL(16,2) NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_alloc_entry (source, source_id, period),
  KEY idx_alloc_entry_tenant (tenant_id, period)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS cash_counts (
  id INT AUTO_INCREMENT PRIMARY KEY,
  tenant_id INT NOT NULL,
  branch_id INT NOT NULL,
  count_date DATE NOT NULL,
  book_balance DECIMAL(16,2) NOT NULL,
  counted DECIMAL(16,2) NOT NULL,
  detail TEXT NULL,
  note VARCHAR(255) NULL,
  counted_by_id INT NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_cash_count (tenant_id, count_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ===== Ho so nhan su, hop dong, nghi phep =====
CREATE TABLE IF NOT EXISTS hr_profiles (
  id INT AUTO_INCREMENT PRIMARY KEY,
  tenant_id INT NOT NULL,
  user_id INT NOT NULL,
  contract_type ENUM('PROBATION','FIXED','INDEFINITE','SEASONAL') NOT NULL DEFAULT 'INDEFINITE',
  contract_number VARCHAR(50) NULL,
  contract_start DATE NULL,
  contract_end DATE NULL,
  insured TINYINT NOT NULL DEFAULT 0,
  insured_salary DECIMAL(14,2) NOT NULL DEFAULT 0,
  region TINYINT NOT NULL DEFAULT 1,
  dependents INT NOT NULL DEFAULT 0,
  tax_code VARCHAR(20) NULL,
  annual_leave_days DECIMAL(4,1) NOT NULL DEFAULT 12,
  note VARCHAR(255) NULL,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_hr_profile_user (user_id),
  KEY idx_hr_profile_tenant (tenant_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS leave_requests (
  id INT AUTO_INCREMENT PRIMARY KEY,
  tenant_id INT NOT NULL,
  user_id INT NOT NULL,
  leave_type ENUM('ANNUAL','SICK','UNPAID','OTHER') NOT NULL DEFAULT 'ANNUAL',
  from_date DATE NOT NULL,
  to_date DATE NOT NULL,
  days DECIMAL(4,1) NOT NULL,
  reason VARCHAR(255) NULL,
  status ENUM('PENDING','APPROVED','REJECTED') NOT NULL DEFAULT 'PENDING',
  decided_by_id INT NULL,
  decided_at DATETIME NULL,
  decision_note VARCHAR(255) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_leave_tenant (tenant_id, status),
  KEY idx_leave_user (user_id, from_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ===== Bao gia =====
CREATE TABLE IF NOT EXISTS quotes (
  id INT AUTO_INCREMENT PRIMARY KEY,
  tenant_id INT NOT NULL,
  branch_id INT NOT NULL,
  code VARCHAR(30) NOT NULL,
  customer_id INT NULL,
  customer_name VARCHAR(255) NOT NULL,
  customer_phone VARCHAR(50) NULL,
  customer_address VARCHAR(500) NULL,
  valid_until DATE NOT NULL,
  discount DECIMAL(14,2) NOT NULL DEFAULT 0,
  total DECIMAL(14,2) NOT NULL DEFAULT 0,
  note TEXT NULL,
  status ENUM('DRAFT','SENT','ACCEPTED','REJECTED') NOT NULL DEFAULT 'DRAFT',
  created_by_id INT NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_quote_code (tenant_id, code),
  KEY idx_quote_tenant (tenant_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS quote_items (
  id INT AUTO_INCREMENT PRIMARY KEY,
  quote_id INT NOT NULL,
  product_id INT NOT NULL,
  variant_id INT NULL,
  name VARCHAR(255) NOT NULL,
  quantity DECIMAL(12,3) NOT NULL,
  unit_price DECIMAL(14,2) NOT NULL,
  line_total DECIMAL(14,2) NOT NULL,
  KEY idx_quote_items (quote_id),
  FOREIGN KEY (quote_id) REFERENCES quotes(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ===== San xuat va gia thanh =====
CREATE TABLE IF NOT EXISTS product_recipes (
  id INT AUTO_INCREMENT PRIMARY KEY,
  tenant_id INT NOT NULL,
  product_id INT NOT NULL,
  material_id INT NOT NULL,
  qty_per_unit DECIMAL(16,4) NOT NULL,
  UNIQUE KEY uq_recipe (product_id, material_id),
  KEY idx_recipe_tenant (tenant_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS productions (
  id INT AUTO_INCREMENT PRIMARY KEY,
  tenant_id INT NOT NULL,
  branch_id INT NOT NULL,
  code VARCHAR(30) NOT NULL,
  product_id INT NOT NULL,
  qty DECIMAL(16,3) NOT NULL,
  material_cost DECIMAL(16,2) NOT NULL DEFAULT 0,
  extra_cost DECIMAL(16,2) NOT NULL DEFAULT 0,
  unit_cost DECIMAL(16,2) NOT NULL DEFAULT 0,
  note VARCHAR(255) NULL,
  prod_date DATE NOT NULL,
  created_by_id INT NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_production_code (tenant_id, code),
  KEY idx_production_tenant (tenant_id, prod_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS production_items (
  id INT AUTO_INCREMENT PRIMARY KEY,
  production_id INT NOT NULL,
  material_id INT NOT NULL,
  qty DECIMAL(16,4) NOT NULL,
  unit_cost DECIMAL(16,2) NOT NULL,
  amount DECIMAL(16,2) NOT NULL,
  KEY idx_production_items (production_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ===== So hoa don =====
CREATE TABLE IF NOT EXISTS invoice_register (
  id INT AUTO_INCREMENT PRIMARY KEY,
  tenant_id INT NOT NULL,
  direction ENUM('SALE','PURCHASE') NOT NULL,
  symbol VARCHAR(20) NOT NULL,
  number VARCHAR(20) NOT NULL,
  issue_date DATE NOT NULL,
  partner_name VARCHAR(255) NOT NULL,
  partner_tax_code VARCHAR(20) NULL,
  amount_before_tax DECIMAL(16,2) NOT NULL,
  vat_rate DECIMAL(4,1) NOT NULL DEFAULT 0,
  vat_amount DECIMAL(16,2) NOT NULL DEFAULT 0,
  total DECIMAL(16,2) NOT NULL,
  order_id INT NULL,
  status ENUM('ISSUED','VOID') NOT NULL DEFAULT 'ISSUED',
  note VARCHAR(255) NULL,
  created_by_id INT NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_invoice_tenant (tenant_id, direction, issue_date),
  KEY idx_invoice_order (order_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ===== Muc tieu doanh thu, chi dinh ky =====
CREATE TABLE IF NOT EXISTS sales_targets (
  id INT AUTO_INCREMENT PRIMARY KEY,
  tenant_id INT NOT NULL,
  month CHAR(7) NOT NULL,
  amount DECIMAL(16,2) NOT NULL,
  note VARCHAR(255) NULL,
  UNIQUE KEY uq_sales_target (tenant_id, month)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS recurring_expenses (
  id INT AUTO_INCREMENT PRIMARY KEY,
  tenant_id INT NOT NULL,
  branch_id INT NOT NULL,
  name VARCHAR(255) NOT NULL,
  amount DECIMAL(16,2) NOT NULL,
  day_of_month TINYINT NOT NULL DEFAULT 1,
  expense_group VARCHAR(20) NOT NULL DEFAULT 'OTHER',
  payment_method ENUM('CASH','BANK_TRANSFER','CARD','QR_CODE') NOT NULL DEFAULT 'BANK_TRANSFER',
  deductible TINYINT NOT NULL DEFAULT 1,
  is_active TINYINT NOT NULL DEFAULT 1,
  created_by_id INT NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_recurring_tenant (tenant_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS recurring_runs (
  id INT AUTO_INCREMENT PRIMARY KEY,
  recurring_id INT NOT NULL,
  month CHAR(7) NOT NULL,
  cashbook_code VARCHAR(50) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_recurring_run (recurring_id, month)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ===== Ke hang, ma can PLU, lich kiem kho, vat tu tieu hao, qua tang theo moc =====
ALTER TABLE products ADD COLUMN plu VARCHAR(10) NULL;

ALTER TABLE products ADD COLUMN high_loss TINYINT NOT NULL DEFAULT 0;

ALTER TABLE inventory ADD COLUMN shelf_min DECIMAL(12,3) NOT NULL DEFAULT 0;

ALTER TABLE inventory ADD COLUMN shelf_qty DECIMAL(12,3) NOT NULL DEFAULT 0;

CREATE TABLE IF NOT EXISTS stock_take_schedules (
  id INT AUTO_INCREMENT PRIMARY KEY,
  tenant_id INT NOT NULL,
  category_id INT NOT NULL,
  every_days INT NOT NULL DEFAULT 7,
  last_done DATE NULL,
  UNIQUE KEY uq_take_schedule (tenant_id, category_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS auto_deduct_rules (
  id INT AUTO_INCREMENT PRIMARY KEY,
  tenant_id INT NOT NULL,
  kind ENUM('CONSUMABLE','GIFT') NOT NULL,
  product_id INT NOT NULL,
  qty DECIMAL(12,3) NOT NULL DEFAULT 1,
  min_total DECIMAL(14,2) NOT NULL DEFAULT 0,
  is_active TINYINT NOT NULL DEFAULT 1,
  KEY idx_auto_rule (tenant_id, kind, is_active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS order_auto_deductions (
  id INT AUTO_INCREMENT PRIMARY KEY,
  order_id INT NOT NULL,
  branch_id INT NOT NULL,
  kind ENUM('CONSUMABLE','GIFT') NOT NULL,
  product_id INT NOT NULL,
  qty DECIMAL(12,3) NOT NULL,
  cost_price DECIMAL(14,2) NOT NULL DEFAULT 0,
  restored TINYINT NOT NULL DEFAULT 0,
  KEY idx_auto_ded_order (order_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ===== Danh sach mo/dong cua, ban giao ca =====
ALTER TABLE pos_shifts ADD COLUMN handover_to_id INT NULL;

ALTER TABLE pos_shifts ADD COLUMN handover_note TEXT NULL;

CREATE TABLE IF NOT EXISTS checklist_items (
  id INT AUTO_INCREMENT PRIMARY KEY,
  tenant_id INT NOT NULL,
  kind ENUM('OPEN','CLOSE') NOT NULL,
  label VARCHAR(255) NOT NULL,
  sort_order INT NOT NULL DEFAULT 0,
  is_active TINYINT NOT NULL DEFAULT 1,
  KEY idx_checklist (tenant_id, kind, is_active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS shift_checklist_results (
  id INT AUTO_INCREMENT PRIMARY KEY,
  shift_id INT NOT NULL,
  kind ENUM('OPEN','CLOSE') NOT NULL,
  label VARCHAR(255) NOT NULL,
  done TINYINT NOT NULL,
  note VARCHAR(255) NULL,
  KEY idx_shift_chk (shift_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ===== Hoan so tren ke khi huy don =====
CREATE TABLE IF NOT EXISTS order_shelf_deductions (
  id INT AUTO_INCREMENT PRIMARY KEY,
  order_id INT NOT NULL,
  branch_id INT NOT NULL,
  product_id INT NOT NULL,
  qty DECIMAL(12,3) NOT NULL,
  restored TINYINT NOT NULL DEFAULT 0,
  KEY idx_shelf_ded_order (order_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

ALTER TABLE order_auto_deductions ADD COLUMN shelf_taken DECIMAL(12,3) NOT NULL DEFAULT 0;

-- Bo sung 24/12/2026: cac cot/bang da co tren may chu that (them bang script mot lan) nhung thieu trong tep nay,
-- khien ban cai moi khong dang ky cua hang / them san pham duoc. May chu dang chay KHONG can chay lai.
ALTER TABLE users ADD COLUMN phone VARCHAR(50) NULL;
ALTER TABLE users ADD COLUMN custom_role_id INT NULL;
ALTER TABLE products ADD COLUMN pack_unit VARCHAR(50) NULL;
ALTER TABLE products ADD COLUMN pack_size DECIMAL(12,3) NOT NULL DEFAULT 1;
ALTER TABLE tenants ADD COLUMN last_daily_report_at DATETIME NULL;
ALTER TABLE tenants ADD COLUMN last_backup_email_at DATETIME NULL;

CREATE TABLE IF NOT EXISTS custom_roles (
  id INT AUTO_INCREMENT PRIMARY KEY,
  tenant_id INT NOT NULL,
  name VARCHAR(100) NOT NULL,
  permissions VARCHAR(500) NOT NULL DEFAULT '',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_custom_roles_tenant (tenant_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS tenant_backup_downloads (
  id INT AUTO_INCREMENT PRIMARY KEY,
  tenant_id INT NOT NULL,
  token CHAR(64) NOT NULL UNIQUE,
  filename VARCHAR(255) NOT NULL,
  expires_at DATETIME NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Chi muc cho so quy (may chu dang chay: tools/migrate_chi_muc.php)
ALTER TABLE cashbook_entries
  ADD INDEX idx_cashbook_branch_ngay (branch_id, created_at),
  ADD INDEX idx_cashbook_order (order_id),
  ADD INDEX idx_cashbook_receipt (receipt_id);

-- Lo hang di theo phieu chuyen kho: cong vao kho nhan khi nhan hang, tra ve lo cu khi huy phieu
CREATE TABLE IF NOT EXISTS stock_transfer_batches (
  id INT AUTO_INCREMENT PRIMARY KEY,
  transfer_item_id INT NOT NULL,
  batch_id INT NULL,
  lot_number VARCHAR(100) NOT NULL,
  expiry_date DATE NULL,
  quantity DECIMAL(12,3) NOT NULL,
  FOREIGN KEY (transfer_item_id) REFERENCES stock_transfer_items(id) ON DELETE CASCADE,
  FOREIGN KEY (batch_id) REFERENCES product_batches(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Lo hang cua tung bien the (NULL: san pham khong co bien the)
ALTER TABLE product_batches ADD COLUMN variant_id INT NULL AFTER product_id;
ALTER TABLE product_batches ADD CONSTRAINT fk_batch_variant FOREIGN KEY (variant_id) REFERENCES product_variants(id) ON DELETE CASCADE;
