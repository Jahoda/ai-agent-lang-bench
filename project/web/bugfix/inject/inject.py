"""Vloží vybrané chyby do kopie aplikace. Usage: inject.py <lang> <dir> <bug,bug,...>"""
import sys
from pathlib import Path

EDITS = {
  "python": {
    "round": [("ledger/money.py",
      "    quotient = (abs(numerator) * 2 + denominator) // (2 * denominator)\n    return -quotient if numerator < 0 else quotient\n",
      "    return (numerator * 2 + denominator) // (2 * denominator)\n")],
    "owner": [("ledger/store.py",
      'row = self._one(f"SELECT {_TX_COLUMNS} FROM transactions WHERE user_id = ? AND id = ?",\n                        user_id, tx_id)',
      'row = self._one(f"SELECT {_TX_COLUMNS} FROM transactions WHERE id = ?", tx_id)')],
    "page": [("ledger/api.py", "offset=(page - 1) * per_page)", "offset=page * per_page)")],
    "transfer": [("ledger/store.py",
      '        """(category, account currency, cents) of the month\'s non-transfer transactions."""\n',
      '        """(category, account currency, cents) of the month\'s transactions."""\n'),
      ("ledger/store.py", " AND t.date <= ? AND t.category != 'transfer'\",", " AND t.date <= ?\",")],
    "leg": [("ledger/store.py",
      '        self._conn.execute("DELETE FROM transactions WHERE user_id = ? AND id IN (?, ?)",\n                           (user_id, tx.id, tx.linked_id if tx.linked_id is not None else tx.id))',
      '        self._conn.execute("DELETE FROM transactions WHERE user_id = ? AND id = ?", (user_id, tx.id))')],
  },
  "typescript": {
    "round": [("src/money.ts",
      "  const abs = numerator < 0n ? -numerator : numerator;\n  const quotient = (2n * abs + divisor) / (2n * divisor);\n  return numerator < 0n ? -quotient : quotient;\n",
      "  const twice = 2n * numerator + divisor;\n  const quotient = twice / (2n * divisor);\n  return twice < 0n && twice % (2n * divisor) !== 0n ? quotient - 1n : quotient;\n")],
    "owner": [("src/store.ts",
      "`SELECT ${TRANSACTION_COLUMNS} WHERE t.user_id = ? AND t.id = ?`, userId, id)",
      "`SELECT ${TRANSACTION_COLUMNS} WHERE t.id = ?`, id)")],
    "page": [("src/routes/transactions.ts", "Math.min((pageNumber - 1) * limit,", "Math.min(pageNumber * limit,")],
    "transfer": [("src/routes/reports.ts", "        if (tx.category === TRANSFER_CATEGORY) continue;\n", ""),
                 ("src/routes/reports.ts", 'import { TRANSFER_CATEGORY } from "./transactions.js";\n', "")],
    "leg": [("src/store.ts",
      "      if (tx.linkedId !== null) this.#run(\"DELETE FROM transactions WHERE id = ?\", tx.linkedId);\n", ""),
      ("src/store.ts", "  /** Deletes a transaction together with its linked leg, if any. */\n", "")],
  },
}

lang, root, bugs = sys.argv[1], Path(sys.argv[2]), sys.argv[3].split(",")
for bug in bugs:
    for rel, old, new in EDITS[lang][bug]:
        p = root / rel
        s = p.read_text()
        assert s.count(old) == 1, (lang, bug, rel, s.count(old))
        p.write_text(s.replace(old, new))
