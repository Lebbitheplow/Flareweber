-- Product options, variants, shipping and tax totals, tracking, order emails,
-- customer email verification, password reset tokens and form read state.
ALTER TABLE products ADD COLUMN options_json TEXT;
ALTER TABLE products ADD COLUMN compare_at_cents INTEGER;
ALTER TABLE products ADD COLUMN requires_shipping INTEGER NOT NULL DEFAULT 1;
ALTER TABLE product_variants ADD COLUMN is_active INTEGER NOT NULL DEFAULT 1;
ALTER TABLE product_variants ADD COLUMN options_json TEXT;
ALTER TABLE product_variants ADD COLUMN position INTEGER NOT NULL DEFAULT 0;
ALTER TABLE inventory ADD COLUMN synced_quantity INTEGER;
ALTER TABLE orders ADD COLUMN customer_name TEXT;
ALTER TABLE orders ADD COLUMN phone TEXT;
ALTER TABLE orders ADD COLUMN subtotal_cents INTEGER;
ALTER TABLE orders ADD COLUMN shipping_cents INTEGER;
ALTER TABLE orders ADD COLUMN tax_cents INTEGER;
ALTER TABLE orders ADD COLUMN discount_cents INTEGER;
ALTER TABLE orders ADD COLUMN shipping_method TEXT;
ALTER TABLE orders ADD COLUMN tracking_number TEXT;
ALTER TABLE orders ADD COLUMN tracking_url TEXT;
ALTER TABLE orders ADD COLUMN fulfilled_at TEXT;
ALTER TABLE orders ADD COLUMN refunded_cents INTEGER NOT NULL DEFAULT 0;
ALTER TABLE orders ADD COLUMN confirmation_sent_at TEXT;
ALTER TABLE orders ADD COLUMN notified_at TEXT;
ALTER TABLE order_items ADD COLUMN title TEXT;
ALTER TABLE order_items ADD COLUMN sku TEXT;
ALTER TABLE customers ADD COLUMN email_verified_at TEXT;
ALTER TABLE customers ADD COLUMN password_changed_at TEXT;
ALTER TABLE form_entries ADD COLUMN read_at TEXT;
CREATE TABLE IF NOT EXISTS customer_tokens (
  token_hash TEXT PRIMARY KEY,
  customer_id INTEGER NOT NULL,
  purpose TEXT NOT NULL,
  expires_at INTEGER NOT NULL,
  used_at TEXT
);
CREATE INDEX IF NOT EXISTS idx_customer_tokens_customer ON customer_tokens(customer_id);
CREATE INDEX IF NOT EXISTS idx_orders_customer ON orders(customer_id);
CREATE INDEX IF NOT EXISTS idx_orders_email ON orders(email);
CREATE INDEX IF NOT EXISTS idx_order_items_order ON order_items(order_id);
CREATE INDEX IF NOT EXISTS idx_form_entries_form ON form_entries(form, id);
CREATE INDEX IF NOT EXISTS idx_variants_product_active ON product_variants(product_id, is_active);
