"""Reverse only approved price changes when checking older immutable audits."""
import copy
import json
from pathlib import Path


def before_cr_atex_pricing(data):
    result = copy.deepcopy(data)
    fixtures = Path(__file__).parents[1] / 'fixtures'
    changes = []
    for name in ('cr-atex-pricing-20261112.json', 'crk-price-20261201.json'):
        changes.extend(json.loads((fixtures / name).read_text())['changes'])
    for change in reversed(changes):
        obj = result[change['scope']]
        if 'id' in change:
            obj = next(item for item in obj if item['id'] == change['id'])
        for key in change['path'][:-1]:
            obj = obj[key]
        key = change['path'][-1]
        assert obj[key] == change['value'], change
        if change['previousPresent']:
            obj[key] = change['previous']
        else:
            del obj[key]
    return result
