#!/bin/bash

INIFILE='/etc/lms/lms.ini'
if [[ -e "$INIFILE" || -L "$INIFILE" ]]; then
    echo "LMS configuration already exists: $INIFILE" >&2
    exit 1
fi

#LMS Dependencies
apt install -y php apache2 postgresql git bash-completion net-tools patch wget mtr \
  php-{intl,gd,pgsql,bcmath,soap,snmp,imap,gmp,iconv,mailparse,mbstring,zip,curl,imagick,pear,xml} \
  libdbi-perl libconfig-inifiles-perl libdbd-pg-perl sudo bsd-mailx

if ! php -r 'exit(PHP_VERSION_ID >= 80100 ? 0 : 1);'; then
    echo "LMS requires PHP 8.1 or later." >&2
    exit 1
fi

apt update
apt dist-upgrade -y

DBNAME='lmsdb'
DBUSER='lmsdbuser'
DBPASS=$(php -r 'echo bin2hex(random_bytes(24));') || exit 1
FQDN=`hostname -f`
APACHEUSER='www-data'
A2SITE='/etc/apache2/sites-available/lms.conf'
PHPINIFILE=`find /etc/php/ -wholename '*apache2/php.ini'`
LMSDIR='/var/www/html/lms'
DEPLOYUSER='lms-deploy'

#System settings
echo -e "pl_PL.UTF-8 UTF-8\nen_GB.UTF-8 UTF-8" > /etc/locale.gen
echo "LC_ALL=pl_PL.UTF-8" >> /etc/default/locale
rm /etc/localtime
ln -s /usr/share/zoneinfo/Europe/Warsaw /etc/localtime
locale-gen

#PHP Settings
sed -i -e 's|;date.timezone =|data.timezone = Europe/Warsaw|g' -e 's|;max_input_vars = 1000|max_input_vars = 100000|g' -e 's|max_execution_time = 60|max_execution_time = 600|g' -e 's|memory_limit = 128M|memory_limit = 2G|g' -e 's|post_max_size = 8M|post_max_size = 20M|g' -e 's|upload_max_filesize = 2M|upload_max_filesize = 15M|g' ${PHPINIFILE}

#LMS APP
useradd --system --user-group --create-home --home-dir /var/lib/lms-deploy --shell /usr/sbin/nologin "$DEPLOYUSER" || exit 1
mkdir "$LMSDIR" || exit 1
chown "$DEPLOYUSER:$DEPLOYUSER" "$LMSDIR" || exit 1
sudo -Hu "$DEPLOYUSER" git clone https://github.com/lmsgit/lms "$LMSDIR" || exit 1

cd "${LMSDIR}" || exit 1
# Verify the Composer installer before running it.
sudo -Hu "$DEPLOYUSER" bash -e <<'COMPOSER' || exit 1
setup=$(mktemp)
trap 'rm -f "$setup"' EXIT
checksum=$(wget -qO- https://composer.github.io/installer.sig)
[[ "$checksum" =~ ^[0-9a-f]{96}$ ]] || exit 1
wget -qO "$setup" https://getcomposer.org/installer
echo "$checksum  $setup" | sha384sum --check
php "$setup"
php composer.phar install --no-dev
php composer.phar --working-dir=userpanel/style/bclean install --no-dev
COMPOSER

for dir in backups cache documents templates_c userpanel/templates_c rtattachments js/xajax_js/deferred \
    storage/rt storage/voipcalls storage/customercalls storage/promotions storage/promotionschemas
do
    mkdir -p "$dir" || exit 1
    chmod -R o-rwx "$dir" || exit 1
    chown -R "$APACHEUSER:$APACHEUSER" "$dir" || exit 1
done

#LMS DB APP
PGCONF=$(sudo -u postgres psql -XAt -d postgres -c 'SHOW hba_file') || exit 1
sudo -u postgres psql -X -v ON_ERROR_STOP=1 -d postgres <<EOF || exit 1
SET password_encryption = 'scram-sha-256';
CREATE ROLE "${DBUSER}" LOGIN PASSWORD '${DBPASS}';
CREATE DATABASE "${DBNAME}" OWNER "${DBUSER}" ENCODING 'UTF8' TEMPLATE template0;
EOF

sed -i "1ilocal ${DBNAME} ${DBUSER} scram-sha-256" "$PGCONF" || exit 1
systemctl reload postgresql || exit 1
PGPASSWORD="$DBPASS" psql -X -v ON_ERROR_STOP=1 -U "$DBUSER" -d "$DBNAME" -f "$LMSDIR/doc/lms.pgsql" || exit 1

#LMS CONFIG
install -d -o root -g "$APACHEUSER" -m 0750 /etc/lms || exit 1
install -o root -g "$APACHEUSER" -m 0640 /dev/null "$INIFILE" || exit 1
cat <<EOF > "$INIFILE" || exit 1
[database]
type = postgres
host = ''
user = ${DBUSER}
password = ${DBPASS}
database = ${DBNAME}

[directories]
sys_dir = ${LMSDIR}
backup_dir = ${LMSDIR}/backups

[rt]
mail_dir = ${LMSDIR}/rtattachements
EOF

#HTTPD CONFIG
cp -f ${LMSDIR}/sample/lms.apache24.conf ${A2SITE}
sed -i -e "s|DocumentRoot /var/www/html/lms|DocumentRoot ${LMSDIR}|g" -e "s|ServerName lms.org.pl|ServerName ${FQDN}|g" -e "s|logs/lms.org.pl-error_log|/var/log/apache2/${FQDN}-error_log|g" -e "s|logs/lms.org.pl-access_log|/var/log/apache2/${FQDN}-access_log|g" -e "s|Directory \"/var/www/html/lms\"|Directory \"${LMSDIR}\"|g" ${A2SITE}

a2enmod rewrite || exit 1
a2ensite lms
systemctl reload apache2
