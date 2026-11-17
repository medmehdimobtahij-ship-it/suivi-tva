#!/usr/bin/env sh
# Suivi TVA : démo hors ligne (données fictives, aucun appel vers l'extérieur). PHP 8.2+ dans le PATH, ou PHP=/chemin/vers/php.
# Identifiant : demo / mot de passe : demo. Les données de démo sont refaites chaque jour (dates toujours actuelles).
cd "$(dirname "$0")" || exit 1
PHP="${PHP:-php}"
PORT="${PORT:-8105}"
if ! "$PHP" -v >/dev/null 2>&1; then
  echo "PHP introuvable : installez PHP 8.2+ (extension mbstring) ou lancez PHP=/chemin/vers/php ./demo.sh" >&2
  exit 1
fi
echo "Suivi TVA - démo : http://127.0.0.1:$PORT  (identifiant demo / mot de passe demo)"
( sleep 1; (xdg-open "http://127.0.0.1:$PORT" || open "http://127.0.0.1:$PORT") >/dev/null 2>&1 ) &
DEMO=1 exec "$PHP" -S "127.0.0.1:$PORT" -t public public/routeur.php
