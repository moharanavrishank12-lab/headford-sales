#!/usr/bin/env bash
# HeadFord Sales Manager - Cloudways par ek baar chalao:  bash scripts/setup-cloudways.sh
# Sawaal poochega, .env banayega, database tables banayega. Keys yahan server par hi type hoti hain, chat mein kabhi nahi.
set -e
cd "$(dirname "$0")/.."
echo "== HeadFord Sales Manager setup =="
set_env() { php -r '$f=".env";$k=$argv[1];$v=$argv[2];$s=file_get_contents($f);$l=$k."=".(preg_match("/[\\s#\"]/",$v)?"\"".addcslashes($v,"\"\\\\")."\"":$v);$s=preg_match("/^".$k."=.*$/m",$s)?preg_replace("/^".$k."=.*$/m",addcslashes($l,"\\\\$"),$s):$s."\n".$l;file_put_contents($f,$s);' "$1" "$2"; }
if [ -f .env ] && grep -q '^APP_KEY=.\+' .env; then
  echo ".env pehle se bana hai. Sirf database update kar raha hoon. (Key badalni ho to: bash scripts/set-key.sh NAAM)"
else
  read -rp "Website address (jaise https://sales.headfordcommerce.com): " URL
  read -rp "Database name (Cloudways > Application > Access Details): " DBN
  read -rp "Database username: " DBU
  read -rsp "Database password: " DBP; echo
  read -rsp "Dashboard ka password (khud socho, 10+ akshar): " DPW; echo
  read -rsp "Claude API key (sk-ant-api..., abhi nahi hai to Enter): " CK; echo
  read -rp "Sender ka Sales token (sender .env ka SALES_SYNC_TOKEN / SENDER_API_TOKEN): " ST
  read -rp "Google OAuth Client ID (abhi nahi to Enter): " GID
  read -rsp "Google OAuth Client secret (abhi nahi to Enter): " GSEC; echo
  read -rp "Razorpay Key ID (pehle rzp_test_..., abhi nahi to Enter): " RID
  read -rsp "Razorpay Key secret: " RSEC; echo
  WH=$(php -r 'echo bin2hex(random_bytes(20));')
  cp .env.example .env
  set_env APP_URL "$URL"; set_env DB_DATABASE "$DBN"; set_env DB_USERNAME "$DBU"; set_env DB_PASSWORD "$DBP"
  set_env DASHBOARD_PASSWORD "$DPW"; set_env CLAUDE_API_KEY "$CK"; set_env SENDER_API_TOKEN "$ST"
  set_env GOOGLE_CLIENT_ID "$GID"; set_env GOOGLE_CLIENT_SECRET "$GSEC"
  set_env RAZORPAY_KEY_ID "$RID"; set_env RAZORPAY_KEY_SECRET "$RSEC"; set_env RAZORPAY_WEBHOOK_SECRET "$WH"
  set_env SALES_MODE test
  php artisan key:generate --force
fi
mkdir -p storage/app/private storage/framework/{cache,sessions,views} storage/logs
chmod -R ug+rwX storage bootstrap/cache 2>/dev/null || true
php artisan migrate --force
php artisan config:clear >/dev/null 2>&1 || true
php artisan config:cache 2>/dev/null || true
php artisan route:cache 2>/dev/null || true
php artisan view:cache 2>/dev/null || true
U=$(grep '^APP_URL=' .env | cut -d= -f2- | tr -d '"')
echo
echo "=================== HO GAYA ==================="
echo "1) Cron (Cloudways > Cron Job Management > Advanced) mein yeh ek line:"
echo "   * * * * * cd $(pwd) && php artisan schedule:run >> /dev/null 2>&1"
echo "2) Google OAuth client mein Redirect URI:  $U/oauth/google/callback"
echo "3) Razorpay > Webhooks > Add:  URL $U/webhooks/razorpay , event payment_link.paid"
echo "   Webhook secret: $(grep '^RAZORPAY_WEBHOOK_SECRET=' .env | cut -d= -f2- | tr -d '"')"
echo "4) Jaanch:  php artisan sales:check"
echo "==============================================="
