#!/usr/bin/env bash
# Regenerates everything that comes from the data model:
#   data/mock-db.json, database/schema.sql, database/seed.sql,
#   docs/data-dictionary.md, docs/erd/*, connection/schema_map.php
# Needs Python 3. The ERD also needs Playwright for Python with Chrome and the elkjs package
# (pip install playwright pypdf; npm install elkjs in tools/); without them the ERD step is skipped.
# Run from anywhere: bash tools/build.sh
set -euo pipefail
cd "$(dirname "$0")"
P=..
mkdir -p out "$P/data" "$P/database" "$P/docs/erd"
python3 seed.py out/mock-db.json > /dev/null
python3 validate.py out/mock-db.json
python3 gen_sql.py out out/mock-db.json > /dev/null
python3 gen_php.py "$P/connection/schema_map.php" > /dev/null
if python3 -c "import playwright, pypdf" 2>/dev/null; then
    { python3 erd_render.py out && cp out/lrn-passion-erd.png out/lrn-passion-erd.pdf out/lrn-passion-erd.svg out/erd-*.svg "$P/docs/erd/"; } || echo "The ERD was not redrawn."
else
    echo "Skipping the ERD (needs Playwright, pypdf and elkjs)."
fi
cp out/mock-db.json "$P/data/mock-db.json"
cp out/schema.sql out/seed.sql "$P/database/"
cp out/data-dictionary.md "$P/docs/data-dictionary.md"
rm -f "$P/data/runtime/mock-db.runtime.json"
echo "Done. The app rebuilds its demo copy on the next page load."
