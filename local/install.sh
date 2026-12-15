#!/bin/bash
set -eu
cd /home/developer/projects/readmypact
test -f frontend/dist/index.html
test -f backend/vendor/autoload.php
setfacl -m u:www-data:--x /home/developer
setfacl -R -m u:www-data:rwX backend/storage backend/bootstrap/cache
find backend/storage backend/bootstrap/cache -type d -exec setfacl -m d:u:developer:rwx,d:u:www-data:rwx {} +
setfacl -m u:www-data:r--,o::--- backend/.env
grep -qwF admin.readmypact.local /etc/hosts || printf '\n127.0.0.1 admin.readmypact.local\n' >> /etc/hosts
sites=/etc/apache2/sites-available
cp -n "$sites/readmypact.local.conf" "$sites/readmypact.local.conf.before-static"
install -m 644 local/readmypact.local.conf local/admin.readmypact.local.conf "$sites/"
a2enmod rewrite headers proxy proxy_http
a2ensite readmypact.local admin.readmypact.local
apache2ctl configtest
systemctl enable --now apache2
systemctl reload apache2
