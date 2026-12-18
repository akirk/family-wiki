"""Wrap the unchanged upstream modules for WordPress classic script loading."""
from pathlib import Path
import re
root = Path(__file__).parent
parts = []
for name in ('model.js', 'connect.js'):
    source = re.sub(r'^import .*\n', '', (root / name).read_text(), flags=re.M)
    parts.append(re.sub(r'^export ', '', source, flags=re.M))
(root / 'agentree.js').write_text('/* Generated from model.js and connect.js. See README.md and LICENSE. */\n(function () {\n' + '\n'.join(parts) + '\nwindow.FamilypediaKinship = { buildModel, kinStretches, bloodPath, kinLayout };\n}());\n')
