-- Seed roles/permissions/settings. No users/secrets here.
SET NAMES utf8mb4;
INSERT IGNORE INTO roles (slug,name) VALUES
  ('super_admin','Super Admin'),('content_manager','Content Manager'),('editor','Editor');
INSERT IGNORE INTO permissions (slug,name) VALUES
  ('admin.access','Admin access'),('content.read','Read content'),('content.write','Write content'),
  ('content.publish','Publish content'),('media.manage','Manage media'),('menu.manage','Manage menus'),
  ('seo.manage','Manage SEO'),('inquiries.view','View inquiries'),('inquiries.manage','Manage inquiries'),
  ('users.manage','Manage users'),('roles.manage','Manage roles'),('audit.view','View audit'),('settings.manage','Manage settings');
-- role_permissions assignment is done in seed.php or manually; super_admin implies all in Auth::can.
INSERT IGNORE INTO settings (`key`,value_json) VALUES
  ('default_lang', JSON_QUOTE('fa')),
  ('langs', JSON_ARRAY('fa','en','ar')),
  ('contact_email', JSON_QUOTE('arayemodern@gmail.com')),
  ('contact_phone', JSON_QUOTE('+989179701172')),
  ('contact_whatsapp', JSON_QUOTE('https://wa.me/989179701172')),
  ('contact_address_fa', JSON_QUOTE('بوشهر، شهرک صنعتی دریایی دلوار')),
  ('contact_address_en', JSON_QUOTE('Bushehr, Dolvar Maritime Industrial Town')),
  ('contact_address_ar', JSON_QUOTE('بوشهر، مدينة دلوار الصناعية البحرية، إيران')),
  ('postal_code', JSON_QUOTE('10315')),
  ('working_hours', JSON_QUOTE('Saturday-Thursday 08:00-17:00'));
