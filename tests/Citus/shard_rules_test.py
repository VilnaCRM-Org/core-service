"""Fixtures for scripts/check_shard_rules.py: one good project, then one mistake each."""

from __future__ import annotations

import os
import subprocess
import sys
import tempfile
import unittest
from pathlib import Path
from unittest import mock

SCRIPT = Path(__file__).resolve().parents[2] / "scripts/check_shard_rules.py"

TABLES = '{"reference": ["kinds"], "distributed": ["orders", "lines"], "local": ["doctrine_migration_versions"]}'
KIND = """<doctrine-mapping xmlns="http://doctrine-project.org/schemas/orm/doctrine-mapping">
<entity name="App\\Kind" table="kinds"><id name="ulid" type="ulid" column="id"><generator strategy="NONE"/></id></entity>
</doctrine-mapping>"""
ORDER = """<doctrine-mapping xmlns="http://doctrine-project.org/schemas/orm/doctrine-mapping">
<entity name="App\\Order" table="orders">
<unique-constraints><unique-constraint name="u" columns="tenant_id,number"/></unique-constraints>
<id name="tenantId" type="tenant_id" column="tenant_id"><generator strategy="NONE"/></id>
<id name="ulid" type="ulid" column="id"><generator strategy="NONE"/></id>
<field name="number" type="string"/>
<many-to-one field="kind" target-entity="App\\Kind"><join-column name="kind_id" referenced-column-name="id"/></many-to-one>
</entity></doctrine-mapping>"""
LINE = """<doctrine-mapping xmlns="http://doctrine-project.org/schemas/orm/doctrine-mapping">
<entity name="App\\Line" table="lines">
<id name="tenantId" type="tenant_id" column="tenant_id"><generator strategy="NONE"/></id>
<id name="ulid" type="ulid" column="id"><generator strategy="NONE"/></id>
<many-to-one field="order" target-entity="App\\Order"><join-columns>
<join-column name="tenant_id" referenced-column-name="tenant_id"/><join-column name="order_id" referenced-column-name="id"/>
</join-columns></many-to-one>
</entity></doctrine-mapping>"""
MIGRATION = """<?php
// A comment may say serial, getConnection() or CREATE TABLE x (id serial).
$this->addSql('CREATE TABLE kinds (id UUID NOT NULL, value TEXT, PRIMARY KEY (id))');
$this->addSql(<<<'SQL'
    CREATE TABLE orders (
        tenant_id UUID NOT NULL,
        id UUID NOT NULL,
        number VARCHAR(255) NOT NULL,
        kind_id UUID NOT NULL REFERENCES kinds (id),
        PRIMARY KEY (tenant_id, id)
    )
    SQL);
$this->addSql('CREATE UNIQUE INDEX u ON orders (tenant_id, number)');
$this->addSql('CREATE TABLE lines (tenant_id UUID, id UUID, order_id UUID, PRIMARY KEY (tenant_id, id),
    FOREIGN KEY (tenant_id, order_id) REFERENCES orders (tenant_id, id))');
$this->addSql('ALTER TABLE lines ADD CONSTRAINT x UNIQUE (tenant_id, order_id)');
"""
SOURCE = """<?php
$builder->innerJoin('o.kind', 'k');
$builder->innerJoin(Order::class, 'o', 'WITH', 'o.tenantId = l.tenantId AND o.ulid = l.order');
$manager->createQuery('SELECT o FROM App\\Order o JOIN o.kind k');
"""


class ShardRulesTest(unittest.TestCase):
    def setUp(self) -> None:
        directory = tempfile.TemporaryDirectory()
        self.addCleanup(directory.cleanup)
        environment = mock.patch.dict(os.environ)
        environment.start()
        self.addCleanup(environment.stop)
        os.environ.pop("PR_LABELS", None)
        self.root = Path(directory.name)
        self.files = {
            "tests/Citus/tables.json": TABLES,
            "config/doctrine/Kind.orm.xml": KIND,
            "config/doctrine/Order.orm.xml": ORDER,
            "config/doctrine/Line.orm.xml": LINE,
            "migrations/Version1.php": MIGRATION,
            "src/Repository.php": SOURCE,
        }

    def check(self, released: bool = False) -> subprocess.CompletedProcess[str]:
        for name, content in self.files.items():
            path = self.root / name
            path.parent.mkdir(parents=True, exist_ok=True)
            path.write_text(content, encoding="utf-8")
        if released:
            self.release()
        return subprocess.run(
            [sys.executable, str(SCRIPT), "--root", str(self.root)], capture_output=True, text=True, check=False
        )

    def release(self) -> None:
        """Make the files the content of origin/main."""
        identity = ("-c", "user.name=test", "-c", "user.email=test@example.com")
        for command in (["init", "-q"], ["add", "."], [*identity, "commit", "-qm", "test"],
                        ["update-ref", "refs/remotes/origin/main", "HEAD"]):
            subprocess.run(["git", "-C", str(self.root), *command], check=True)

    def assert_rejected(self, *messages: str, count: int | None = None) -> None:
        result = self.check()
        self.assertEqual(1, result.returncode, result.stdout)
        for message in messages:
            self.assertIn(message, result.stderr)
        self.assertIn(f"{count or len(messages)} violation(s)", result.stderr, result.stderr)

    def change(self, name: str, old: str, new: str) -> None:
        self.assertIn(old, self.files[name])
        self.files[name] = self.files[name].replace(old, new)

    def test_accepts_a_project_that_follows_the_rules(self) -> None:
        result = self.check()
        self.assertEqual(0, result.returncode, result.stderr)

    def test_mapping_needs_the_tenant_in_the_primary_key(self) -> None:
        self.change("config/doctrine/Order.orm.xml", '<id name="tenantId"', '<field name="tenantId"')
        self.change(
            "config/doctrine/Order.orm.xml",
            'column="tenant_id"><generator strategy="NONE"/></id>\n<id name="ulid"',
            'column="tenant_id"/>\n<id name="ulid"',
        )
        self.assert_rejected("orders: the primary key (id) needs tenant_id")

    def test_mapping_needs_the_tenant_in_unique_keys(self) -> None:
        self.change("config/doctrine/Order.orm.xml", 'columns="tenant_id,number"', 'columns="number"')
        self.change("config/doctrine/Order.orm.xml", 'type="string"', 'type="string" unique="true"')
        self.assert_rejected("orders: the unique key (number) needs tenant_id", count=2)

    def test_mapping_needs_the_tenant_in_foreign_keys_to_tenant_tables(self) -> None:
        self.change(
            "config/doctrine/Line.orm.xml", '<join-column name="tenant_id" referenced-column-name="tenant_id"/>', ""
        )
        self.assert_rejected("lines: the foreign key to orders (order_id) needs tenant_id")

    def test_mapping_must_not_let_the_database_generate_ids(self) -> None:
        self.change("config/doctrine/Kind.orm.xml", 'strategy="NONE"', 'strategy="IDENTITY"')
        self.assert_rejected("kinds lets the database generate its id")

    def test_every_table_must_be_listed(self) -> None:
        self.change("tests/Citus/tables.json", '"kinds"', "")
        self.assert_rejected("Kind.orm.xml: kinds is not in", "Version1.php:3: kinds is not in")

    def test_a_table_with_a_tenant_is_not_a_reference_table(self) -> None:
        self.change("migrations/Version1.php", "kinds (id UUID NOT NULL,", "kinds (id UUID NOT NULL, tenant_id UUID,")
        self.assert_rejected("kinds has tenant_id, so it must be listed as distributed")

    def test_migration_without_a_tenant_column(self) -> None:
        self.change("migrations/Version1.php", "        tenant_id UUID NOT NULL,\n", "")
        self.change("migrations/Version1.php", "PRIMARY KEY (tenant_id, id)\n", "PRIMARY KEY (id)\n")
        self.assert_rejected("orders is a tenant table without tenant_id", "orders: the primary key (id) needs")

    def test_migration_without_a_primary_key(self) -> None:
        self.change("migrations/Version1.php", ",\n        PRIMARY KEY (tenant_id, id)\n", "\n")
        self.assert_rejected("orders has no primary key")

    def test_migration_with_wrong_unique_keys(self) -> None:
        self.change("migrations/Version1.php", "ON orders (tenant_id, number)", "ON orders (lower(number))")
        self.change("migrations/Version1.php", "number VARCHAR(255) NOT NULL", "number VARCHAR(255) NOT NULL UNIQUE")
        self.change("migrations/Version1.php", "UNIQUE (tenant_id, order_id)", "UNIQUE (order_id)")
        self.assert_rejected(
            "orders: the unique key (lower(number)) needs", "orders: the unique key (number)", "lines: the unique key"
        )

    def test_migration_with_a_wrong_foreign_key(self) -> None:
        self.change("migrations/Version1.php", "FOREIGN KEY (tenant_id, order_id)", "FOREIGN KEY (order_id)")
        self.assert_rejected("lines: the foreign key to orders (order_id) needs tenant_id")

    def test_a_reference_table_must_not_refer_to_a_tenant_table(self) -> None:
        self.change("migrations/Version1.php", "value TEXT,", "value UUID REFERENCES orders (id),")
        self.assert_rejected("kinds has no tenant, so it must not refer to orders")

    def test_sequence_ids(self) -> None:
        for column in (
            "value BIGSERIAL,",
            "value INT GENERATED ALWAYS AS IDENTITY,",
            "value INT DEFAULT nextval(\\'s\\'),",
        ):
            with self.subTest(column):
                self.files["migrations/Version1.php"] = MIGRATION.replace("value TEXT,", column)
                self.assert_rejected("uses a sequence id")

    def test_migrations_that_the_check_cannot_read(self) -> None:
        self.files["migrations/Version2.php"] = '<?php $schema->createTable("x"); $this->addSql("CREATE TABLE {$t} (i INT)");'
        self.assert_rejected("write CREATE TABLE as SQL", "write the table name in CREATE TABLE literally")

    def test_a_new_migration_must_not_delete_data(self) -> None:
        for code in (
            "$this->addSql('DROP TABLE lines');",
            "$this->addSql('ALTER TABLE lines DROP COLUMN order_id');",
            "$this->addSql('ALTER TABLE lines ADD note TEXT, DROP order_id');",
            "$this->addSql('CREATE INDEX i ON lines (id); alter table lines drop order_id');",
            "$this->addSql(<<<SQL\n  TRUNCATE lines\n  SQL);",
            "$schema->dropTable('lines');",
            "$this->addSql('DELETE FROM lines');",
            "$this->addSql('DROP /* x */ TABLE lines');",
            "$this->addSql('DROP/* x */TABLE lines');",
            """$this->addSql("TRUNCATE \\"lines\\"");""",
            "$this->addSql('DROP ' . 'TABLE lines');",
            '$this->addSql("ALTER TABLE \\"lines\\" DROP order_id");',
            "$this->addSql('ALTER TABLE app.lines DROP order_id');",
            """$this->addSql("ALTER TABLE lines ALTER note SET DEFAULT 'x', DROP order_id");""",
            "$this->addSql(sprintf('ALTER TABLE %s DROP %s', $table, $column));",
        ):
            with self.subTest(code):
                self.files["migrations/Version2.php"] = "<?php\n" + code
                line = 3 if "<<<" in code else 2
                self.assert_rejected(f"Version2.php:{line}: deletes data; that needs the label approved-config-change")

    def test_what_deletes_no_data(self) -> None:
        self.files["migrations/Version2.php"] = """<?php // DROP TABLE lines
$this->addSql("ALTER TABLE lines ADD kind TEXT DEFAULT 'truncate'");
$this->addSql('ALTER TABLE lines DROP  CONSTRAINT x, ALTER COLUMN order_id DROP NOT NULL');
foreach (['ALTER TABLE lines ADD note TEXT', 'DROP INDEX i'] as $sql) { $this->addSql($sql); }"""
        self.assertEqual(0, self.check().returncode)

    def test_the_label_or_main_allows_a_deletion(self) -> None:
        self.files["migrations/Version2.php"] = "<?php $this->addSql('DROP TABLE lines');"
        for labels, status in (
            ("bug\napproved-config-change", 0),
            ("bug, approved-config-change", 0),
            ("not-approved-config-change", 1),
        ):
            with self.subTest(labels), mock.patch.dict(os.environ, {"PR_LABELS": labels}):
                self.assertEqual(status, self.check().returncode)
        self.assertEqual(1, self.check().returncode)
        self.assertEqual(0, self.check(released=True).returncode)

    def test_request_path_must_not_join_across_tenants(self) -> None:
        for join in (
            "$builder->innerJoin(Order::class, 'o', 'WITH', 'o.ulid = l.order');",
            "$builder->leftJoin('l.order', 'o');",
            "$manager->createQuery('SELECT l FROM App\\Line l JOIN l.order o');",
            "$manager->createQuery('SELECT l FROM App\\Line l JOIN App\\Order o WITH o.ulid = l.ulid');",
        ):
            with self.subTest(join):
                self.files["src/Repository.php"] = "<?php\n" + join
                self.assert_rejected("Repository.php:2: joins a tenant entity without a condition on tenantId")

    def test_request_path_must_not_go_past_the_filter(self) -> None:
        for code, message in (
            ("$manager->getConnection();", "uses the database connection directly"),
            ("use Doctrine\\DBAL\\Connection;", "uses the database connection directly"),
            ("$manager->createNativeQuery($sql, $map);", "uses a native query"),
            ("$db->executeStatement($sql);", "runs SQL directly"),
            ("$db->fetchAllAssociative($sql);", "runs SQL directly"),
            ("$manager->getFilters()->disable('tenant');", "switches a Doctrine filter off"),
            ("$filters->suspend($name);", "switches a Doctrine filter off"),
            ("$sql = 'SELECT id FROM orders';", "contains raw SQL"),
            ("$sql = \"UPDATE orders SET number = 1\";", "contains raw SQL"),
        ):
            with self.subTest(code):
                self.files["src/Repository.php"] = "<?php\n" + code
                self.assert_rejected(message)

    def test_the_allow_list_names_exact_files(self) -> None:
        self.files["src/Shared/Infrastructure/Database/DatabaseCleaner.php"] = "<?php $manager->getConnection();"
        self.assertEqual(0, self.check().returncode)
        self.files["src/Shared/Infrastructure/Database/Other.php"] = "<?php $manager->getConnection();"
        self.assert_rejected("Database/Other.php:1: uses the database connection directly")


if __name__ == "__main__":
    unittest.main()
