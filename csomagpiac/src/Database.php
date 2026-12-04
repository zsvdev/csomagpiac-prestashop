<?php
/**
 * Vékony réteg a PrestaShop Db osztálya fölött: a könyvtár lekérdezései {rows, row, num_rows} eredményt
 * várnak (a WooCommerce / OpenCart változattal közös kód miatt).
 *
 * @package Csomagpiac\PrestaShop
 */
namespace Csomagpiac\PrestaShop;

class Database {
	private \Db $db;

	public function __construct(?\Db $db = null) {
		$this->db = $db ?? \Db::getInstance();
	}

	/**
	 * @return object{rows: array<int, array<string, mixed>>, row: array<string, mixed>, num_rows: int}|bool
	 * @throws \PrestaShopDatabaseException Hibás lekérdezésnél.
	 */
	public function query(string $sql): object|bool {
		if (preg_match('/^\s*(SELECT|SHOW|DESCRIBE|EXPLAIN)\b/i', $sql)) {
			$rows = $this->db->executeS($sql, true, false);

			if ($rows === false) {
				throw new \PrestaShopDatabaseException($this->db->getMsgError() ?: 'Query failed');
			}

			$rows = is_array($rows) ? $rows : [];

			return (object)['rows' => $rows, 'row' => $rows[0] ?? [], 'num_rows' => count($rows)];
		}

		if (!$this->db->execute($sql, false)) {
			throw new \PrestaShopDatabaseException($this->db->getMsgError() ?: 'Query failed');
		}

		return true;
	}

	/**
	 * Szöveg escape-elése SQL-hez (a HTML-t nem szűri, a tárolt adatok nyers szövegek).
	 */
	public function escape(string $value): string {
		return $this->db->escape($value, true);
	}

	public function countAffected(): int {
		return (int)$this->db->Affected_Rows();
	}

	public function getLastId(): int {
		return (int)$this->db->Insert_ID();
	}
}
