#!/bin/bash

# Use a CentOS 7.x Minimal Server version.
# Prepare config section.
# From root account run: bash ./lms-postgresql-centos7-install.sh


#####config###
enable_ssl=no

FQDN=lms.example.com
WEBMASTER_EMAIL=hostmaster@example.com
LMS_DIR=/var/www/html/lms

backup_dir=/mnt/backup/lms

shell_user=lms
shell_group=lms

lms_db_host=localhost
lms_db_user=lms
lms_db=lms

#####install#####
if [[ -e /etc/lms/lms.ini || -L /etc/lms/lms.ini ]]; then
    echo "LMS configuration already exists: /etc/lms/lms.ini" >&2
    exit 1
fi

yum install httpd -y

sed  's/^\([^#]\)/#\1/g' -i /etc/httpd/conf.d/welcome.conf
touch /var/www/html/index.html

yum install postgresql-server postgresql-contrib -y
postgresql-setup initdb
systemctl start postgresql
systemctl enable postgresql

yum install php -y
if ! php -r 'exit(PHP_VERSION_ID >= 80100 ? 0 : 1);'; then
    echo "LMS requires PHP 8.1 or later." >&2
    exit 1
fi
lms_db_password=$(php -r 'echo bin2hex(random_bytes(24));') || exit 1
yum install php-pgsql -y
yum install php-gd -y
yum install php-mbstring -y
yum install php-posix -y
yum install php-bcmath -y
yum install php-xml -y
yum install bison-* -y
yum install flex -y
yum install flex-devel -y
yum install unzip -y
yum install mod_ssl -y
yum install perl-Config-IniFiles -y
yum install perl-Mail-Sender -y
yum install wget -y
yum install policycoreutils-python -y
yum install setroubleshoot -y
yum groupinstall "Development Tools" -y

echo "date.timezone =Europe/Warsaw" >> /etc/php.ini

install -d -o root -g apache -m 0750 /etc/lms || exit 1
install -o root -g apache -m 0640 /dev/null /etc/lms/lms.ini || exit 1

echo "[database]" >> /etc/lms/lms.ini
echo "type = postgres" >> /etc/lms/lms.ini
echo "host = $lms_db_host" >> /etc/lms/lms.ini
echo "user = $lms_db_user" >> /etc/lms/lms.ini
echo "password = $lms_db_password" >> /etc/lms/lms.ini
echo "database = $lms_db" >> /etc/lms/lms.ini

echo "[directories]" >> /etc/lms/lms.ini
echo "sys_dir          = $LMS_DIR" >> /etc/lms/lms.ini
echo "backup_dir       = $backup_dir" >> /etc/lms/lms.ini
echo "userpanel_dir  = $LMS_DIR/userpanel" >> /etc/lms/lms.ini

mkdir -p $backup_dir
chown -R 48:48 $backup_dir
chmod -R u=rwX,go= "$backup_dir"

useradd "$shell_user" || exit 1
mkdir "$LMS_DIR" || exit 1
chown "$shell_user:$shell_group" "$LMS_DIR" || exit 1

su "$shell_user" -c "git clone https://github.com/lmsgit/lms.git '$LMS_DIR'" || exit 1
su "$shell_user" -c "cd '$LMS_DIR' && bash -e" <<'COMPOSER' || exit 1
setup=$(mktemp)
trap 'rm -f "$setup"' EXIT
checksum=$(wget -qO- https://composer.github.io/installer.sig)
[[ "$checksum" =~ ^[0-9a-f]{96}$ ]] || exit 1
wget -qO "$setup" https://getcomposer.org/installer
echo "$checksum  $setup" | sha384sum --check
php "$setup"
php composer.phar install --no-dev
COMPOSER

mkdir $LMS_DIR/img/xajax_js/deferred
chown -R 48:48 $LMS_DIR/templates_c
chmod -R 755 $LMS_DIR/templates_c
chown -R 48:48 $LMS_DIR/backups
chmod -R u=rwX,go= "$LMS_DIR/backups"
chown -R 48:48 $LMS_DIR/documents
chmod -R u=rwX,go= "$LMS_DIR/documents"
chown -R 48:48 $LMS_DIR/img/xajax_js/deferred
chmod -R 755 $LMS_DIR/img/xajax_js/deferred
chown 48:48 $LMS_DIR/userpanel/templates_c
chmod 755 $LMS_DIR/userpanel/templates_c

touch /etc/httpd/conf.d/lms.conf

echo "<VirtualHost *:80>" >> /etc/httpd/conf.d/lms.conf
echo "    ServerAdmin $WEBMASTER_EMAIL" >> /etc/httpd/conf.d/lms.conf
echo "    DocumentRoot $LMS_DIR" >> /etc/httpd/conf.d/lms.conf
echo "    <Directory $LMS_DIR>" >> /etc/httpd/conf.d/lms.conf
echo "        AllowOverride AuthConfig FileInfo Options=Indexes" >> /etc/httpd/conf.d/lms.conf
echo "        Options -Indexes" >> /etc/httpd/conf.d/lms.conf
echo "    </Directory>" >> /etc/httpd/conf.d/lms.conf
echo "    ServerName $FQDN" >> /etc/httpd/conf.d/lms.conf
echo "    ErrorLog logs/$FQDN-error_log" >> /etc/httpd/conf.d/lms.conf
echo "    CustomLog logs/$FQDN-access_log common" >> /etc/httpd/conf.d/lms.conf
echo "</VirtualHost>" >> /etc/httpd/conf.d/lms.conf

su - postgres -c "createuser -DRS $lms_db_user"
su - postgres -c "createdb -E UNICODE -O $lms_db_user $lms_db"
su - postgres -c "psql -X -v ON_ERROR_STOP=1 -d postgres" <<EOF || exit 1
ALTER USER "$lms_db_user" WITH PASSWORD '$lms_db_password';
EOF
su - $shell_user -c "psql -f $LMS_DIR/doc/lms.pgsql"
su - postgres -c "cp data/pg_hba.conf data/pg_hba.conf.bak"
su - postgres -c "echo local   all             all                                     md5   >data/pg_hba.conf"
su - postgres -c "echo host    all             all             127.0.0.1/32            ident >>data/pg_hba.conf"
su - postgres -c "echo host    all             all             ::1/128                 ident >>data/pg_hba.conf"

systemctl restart postgresql
systemctl restart httpd.service
systemctl enable httpd.service

firewall-cmd --zone=public --add-service=http
firewall-cmd --zone=public --permanent --add-service=http

selinux_status=$(getenforce)

if [ $selinux_status == Enforcing ]
then
  wget http://$FQDN
  ausearch -c 'httpd' --raw | audit2allow -M my-httpd
  semodule -i my-httpd.pp
fi


if [ $enable_ssl == yes ]
then
  yum install epel-release -y
  yum install python-certbot-apache -y
  certbot --apache -d $FQDN
  systemctl restart httpd.service
  firewall-cmd --zone=public --add-service=https
  firewall-cmd --zone=public --permanent --add-service=https
else
  echo "If you want using SSL encryption later, run:"
  echo
  echo "yum install epel-release -y"
  echo "yum install python-certbot-apache -y"
  echo "certbot --apache -d $FQDN"
  echo "systemctl restart httpd.service"
  echo "firewall-cmd --zone=public --add-service=https"
  echo "firewall-cmd --zone=public --permanent --add-service=https"
fi

echo
echo "LMS DIR $LMS_DIR"
echo "LMS shell user account: $shell_user"
