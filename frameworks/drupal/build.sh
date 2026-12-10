#!/usr/bin/env bash
# Rebuilds the site from nothing.
#
#   1. Installs Drupal with the minimal profile and a private file system (private/). Applies the graph_dev recipe:
#      the modules the later steps build on, the graph and auditfiles modules, and Gin as the admin theme. Creates the
#      people the browser suite logs in as. These are the only steps not done in a browser.
#   2. Configures the site through the admin UI with Playwright:
#      - a CKEditor text format.
#      - content types, media types and paragraph types.
#      - fields and references, vocabularies and term references.
#      - languages and translation settings.
#      - a moderation workflow for venues.
#      - a job application webform with file uploads.
#      - block types and a Layout Builder content type.
#      - the menu blocks in the block layout.
#   3. Exports the configuration to config/sync for analysis.
#   4. Creates content through the UI:
#      - media from real image files, and documents in the private file system.
#      - remote videos (YouTube and Vimeo) from the graph_dev oEmbed fixtures, so nothing is fetched.
#      - one finding of each File audit report of self-hosted media (auditfiles): a media item with a deleted file,
#        an unused media item, an image uploaded straight to a page, two media items of one file, and an embed of a
#        deleted media item.
#      - job applications with uploads to the webform, by logged in users and by a visitor, one with the CV file
#        deleted afterwards.
#      - taxonomy terms, people, venues, events and reusable blocks.
#      - a mostly blank landing page, made the front page.
#      - landing pages: one hotlinks the media files from rich text, one embeds media and content, one embeds a
#        webform, and one relates content and media with a dynamic entity reference. Some pages have URL aliases and
#        redirects to them, one links to those pages in every way, and one has broken links to pages and files of
#        the site and of other sites that do not exist.
#      - translations.
#      - venues with revision histories (forward revisions, drafts only, published defaults) in one and three
#        languages.
#      - layout pages with sections of inline and reusable blocks, built in Layout Builder.
#      - menu links to the pages, and reusable blocks in the block layout.
#   5. Builds the graph from the content in the Drupal database (`dr graph:load drupal`). Seeds each graph that the
#      site configures (the site graph from the recipe, and the auditfiles graph) with the graph sources
#      (`dr graph:seed`).
#
#   ./build.sh            full rebuild
#   ./build.sh --content  restores the snapshot taken after step 2 and redoes only step 4
#   ./build.sh --site     only step 1, on a started site with the Composer packages installed
#   ./build.sh --browser  only steps 2 to 4, after --site, with the browser packages installed
#   ./build.sh --graph    only step 5
#
# --site, --browser and --graph split the full rebuild for CI. CI installs the packages in between, and skips --site
# and --browser when the site is restored from an earlier run.
#
# BUILD_ON_HOST=1 runs --site and --browser on this machine instead of in DDEV. PHP, pnpm and the browsers must be
# installed on this machine, the database at db:3306 and the site at BASE_URL (CI:
# .github/workflows/drupal-site.yml).
set -euo pipefail
cd "$(dirname "$0")"

if [ -n "${BUILD_ON_HOST:-}" ]; then
  root=$PWD
  db_url=mysql://db:db@db/db
  # Runs a command line, as `ddev exec` does.
  on_site() { bash -c "$*"; }
  drush() { vendor/bin/drush "$@"; }
  playwright() { (cd browser && pnpm exec playwright test "$@"); }
else
  root=/var/www/html
  db_url=
  on_site() { ddev exec "$@"; }
  drush() { ddev drush "$@"; }
  playwright() { ddev exec -s playwright pnpm exec playwright test "$@"; }
fi
graph() {
  on_site vendor/bin/dr graph:load drupal --reset
  on_site vendor/bin/dr graph:seed
}

site() {
  drush site:install minimal -y ${db_url:+"--db-url=$db_url"} \
    --site-name="Falkor Drupal" --account-name=admin --account-pass=admin
  # The private file system (private://), which the Document media type uploads to. The directory is private/,
  # outside the web root, so neither the DDEV nginx nor the PHP built-in server serves the files.
  #
  # settings.php is kept between rebuilds, so the setting is added only once. The setting is added before the recipe,
  # because the module installs of the recipe rebuild the container with the private stream wrapper. The installer
  # makes settings.php read-only.
  local settings=web/sites/default/settings.php
  if ! grep -q "^\$settings\['file_private_path'\]" "$settings"; then
    chmod u+w "$settings"
    printf '\n%s\n%s\n' "// The private file system, outside the web root (build.sh)." \
      "\$settings['file_private_path'] = \$app_root . '/../private';" >> "$settings"
  fi
  # Creates the bucket of the s3:// scheme (flysystem.filesystem.s3 in the recipe) on RustFS. Creating the bucket
  # again is not an error. The header is the hash of the empty body. S3 requires the header, and older curl versions
  # (7.88 in DDEV) do not send it.
  on_site curl -fsS -o /dev/null --aws-sigv4 aws:amz:us-east-1:s3 --user graph:graph-secret -X PUT \
    -H x-amz-content-sha256:e3b0c44298fc1c149afbf4c8996fb92427ae41e4649b934ca495991b7852b855 http://s3:9000/graph
  on_site vendor/bin/dr recipe:apply "$root/recipes/graph_dev"
  # Creates the schema of each graph that the site configures (the site graph from the recipe, and the auditfiles graph
  # in a separate namespace). Nothing else creates the schema. The graphs are updated as the people and content below
  # are saved.
  on_site vendor/bin/dr graph:seed
  # Creates the people the browser suite works as. Each person is an administrator (the role from the recipe), with
  # the password the same as the name.
  #
  # The suite does not use the first user (uid 1), because the graph skips uid 1 as a site account. The graph has an
  # edge from a page to the people who own, created and revised the page only for people in the graph. editor builds
  # the site. reviewer and translator revise and translate the venue histories.
  for user in editor reviewer translator; do
    drush user:create "$user" --password="$user" --mail="$user@example.com"
    drush user:role:add administrator "$user"
  done
  # Create this month's upload directory up front. If the first upload creates the directory, Docker
  # Desktop's bind mount can show later uploads a stale view and Drupal refuses to save the uploads.
  on_site 'mkdir -p web/sites/default/files/$(date +%Y-%m) private/$(date +%Y-%m)'
}

browser() {
  # The graph_dev recipe has already set the admin theme and installed the modules.
  playwright 03-text-formats 04-content-types 05-media-types 06-paragraph-types 07-node-fields 07-taxonomy 08-languages 09-moderation 09-layout-builder 09-block-layout 09-webforms
  # Takes the snapshot for --content, which only runs in DDEV.
  if [ -z "${BUILD_ON_HOST:-}" ]; then
    rm -f .ddev/db_snapshots/configured-*
    ddev snapshot --name=configured
  fi
  drush config:export -y

  playwright 10- 11- 12- 13- 14- 15-
}

case "${1:-}" in
  --content)
    ddev snapshot restore configured
    playwright 10- 11- 12- 13- 14- 15-
    graph
    exit
    ;;
  --site) site; exit ;;
  --browser) browser; exit ;;
  --graph) graph; exit ;;
esac

# Clear uploads left by the previous build, on disk and in the bucket.
ddev stop
rm -rf web/sites/default/files private
docker volume rm -f "ddev-$(sed -n 's/^name: //p' .ddev/config.yaml)-s3" >/dev/null
ddev start
ddev composer install --no-interaction
site
ddev exec -s playwright pnpm install --frozen-lockfile
browser
graph

echo "Built: $(ddev describe -j | jq -r .raw.primary_url) (editor / editor). Configuration: config/sync/"
