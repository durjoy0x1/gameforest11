# Deployment (Ubuntu VPS)

## 1. System packages
```bash
sudo apt update
sudo apt install -y python3-venv python3-pip mysql-server nginx certbot python3-certbot-nginx git
```

## 2. Database
```bash
sudo mysql -u root -p <<'SQL'
CREATE DATABASE gameforest CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'gameforest_app'@'localhost' IDENTIFIED BY 'choose-a-strong-password';
GRANT ALL PRIVILEGES ON gameforest.* TO 'gameforest_app'@'localhost';
FLUSH PRIVILEGES;
SQL
```

## 3. Application
```bash
sudo mkdir -p /var/www/gameforest && sudo chown $USER /var/www/gameforest
git clone <your-repo> /var/www/gameforest   # or scp/rsync this project there
cd /var/www/gameforest
python3 -m venv venv
source venv/bin/activate
pip install -r requirements.txt

cp .env.example .env
# edit .env: SECRET_KEY, DB_*, FIELD_ENCRYPTION_KEY, JWT_SECRET, support links, etc.
# generate secrets with the python one-liners documented inline in .env.example

# Apply the schema (Stage 1 tables now; later stages add Alembic migrations)
mysql -u gameforest_app -p gameforest < docs/schema.sql

# Seed roles/permissions + create the first Owner login
flask shell
>>> from seeds.seed_roles_permissions import run, create_initial_owner
>>> run()
>>> create_initial_owner("you@yourdomain.com", "a-strong-password")
>>> exit()

pytest   # run the test suite before going further
```

## 4. Process manager + reverse proxy
```bash
sudo useradd -r -s /bin/false gameforest  # if not already created
sudo mkdir -p /var/log/gameforest && sudo chown gameforest /var/log/gameforest

sudo cp systemd/gameforest.service /etc/systemd/system/
sudo systemctl daemon-reload
sudo systemctl enable --now gameforest

sudo cp nginx/gameforest.conf /etc/nginx/sites-available/
sudo ln -s /etc/nginx/sites-available/gameforest.conf /etc/nginx/sites-enabled/
sudo nginx -t && sudo systemctl reload nginx
sudo certbot --nginx -d gameforest.example -d www.gameforest.example
```

## 5. Backups
Until Stage 10 ships an automated backup job, set up a daily cron doing:
```bash
mysqldump -u gameforest_app -p gameforest | gzip > /var/backups/gameforest/$(date +%F).sql.gz
```
and copy `/var/www/gameforest/media` offsite on the same schedule. Never
delete a backup of `orders`/`payment_transactions` — Section 37 requires
financial history to survive product and even account changes.
