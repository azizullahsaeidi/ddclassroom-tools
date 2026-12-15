<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

class MergeDuplicateSubGradesSeeder extends Seeder
{
    private const ASSIGNMENT_TABLES = [
        'class_responsibles',
        'sub_grade_subject_semesters',
        'skipped_grade_subjects',
    ];

    public function run(): void
    {
        [$references, $foreignKeys] = $this->findReferences();

        $removed = DB::transaction(function () use ($references, $foreignKeys) {
            $subGrades = DB::table('sub_grades')
                ->whereNotNull('country_id')
                ->whereNotNull('grade_id')
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            $groups = $subGrades
                ->filter(fn ($subGrade) => trim($subGrade->level ?? '') !== '')
                ->groupBy(fn ($subGrade) => json_encode([
                    $subGrade->country_id,
                    $subGrade->grade_id,
                    $this->normalizeSection($subGrade->level),
                ]));

            $removed = 0;

            foreach ($groups as $group) {
                $keep = $group->first();

                foreach ($group->skip(1) as $duplicate) {
                    $this->mergeSubGrade($duplicate->id, $keep->id, $references, $foreignKeys);
                    $removed++;
                }
            }

            return $removed;
        });

        $this->command?->info("Merged {$removed} duplicate sub-grades.");
    }

    private function findReferences(): array
    {
        $tables = array_column(Schema::getTables(), 'name');
        dd($tables);
        $references = [];
        $foreignKeys = [];
        foreach ($tables as $table) {
            $foreignKeys[$table] = Schema::getForeignKeys($table);
            if (Schema::hasColumn($table, 'sub_grade_id')) {
                $references[$table] = Schema::getIndexes($table);
            }
            foreach ($foreignKeys[$table] as $foreign) {
                if ($foreign['foreign_table'] === 'sub_grades' && $foreign['columns'] !== ['sub_grade_id']) {
                    throw new RuntimeException("Unexpected sub-grade reference in {$table}; review it before merging.");
                }
            }
        }

        return [$references, $foreignKeys];
    }

    private function mergeSubGrade(int $source, int $target, array $references, array $foreignKeys): void
    {
        foreach ($references as $table => $indexes) {
            $uniqueIndexes = array_filter($indexes, fn ($index) => $index['unique'] && in_array('sub_grade_id', $index['columns'], true)
            );

            if ($uniqueIndexes) {
                $this->resolveIdenticalAssignments($table, $uniqueIndexes, $foreignKeys, $source, $target);
            }

            DB::table($table)->where('sub_grade_id', $source)->update(['sub_grade_id' => $target]);
        }

        foreach (array_keys($references) as $table) {
            if (DB::table($table)->where('sub_grade_id', $source)->exists()) {
                throw new RuntimeException("Unmoved references in {$table} for sub-grade {$source}.");
            }
        }

        DB::table('sub_grades')->where('id', $source)->delete();
    }

    private function normalizeSection(string $section): string
    {
        $section = mb_strtoupper(trim($section));

        return match ($section) {
            'الف' => 'A',
            'ب' => 'B',
            'ج' => 'C',
            'دال', 'د' => 'D',
            'ه', 'هـ' => 'E',
            default => $section,
        };
    }

    private function resolveIdenticalAssignments(string $table, array $indexes, array $foreignKeys, int $source, int $target): void
    {
        foreach (DB::table($table)->where('sub_grade_id', $source)->orderBy('id')->get() as $row) {
            foreach ($indexes as $index) {
                $existing = $this->findConflictingRow($table, $index['columns'], $row, $target);

                if (! $existing) {
                    continue;
                }
                $ignored = array_flip(['id', 'sub_grade_id', 'created_at', 'updated_at']);
                $identical = array_diff_key((array) $row, $ignored) == array_diff_key((array) $existing, $ignored);
                $assignment = in_array($table, self::ASSIGNMENT_TABLES, true);
                if (! $assignment || ! $identical) {
                    throw new RuntimeException("Merge conflict in {$table}: rows {$row->id} and {$existing->id}, sub-grades {$source} → {$target}. No changes committed.");
                }
                // Never delete an assignment that another table references.
                foreach ($foreignKeys as $childTable => $keys) {
                    foreach ($keys as $foreign) {
                        if ($foreign['foreign_table'] === $table) {
                            throw new RuntimeException("{$childTable} references {$table}; review duplicate assignments before merging.");
                        }
                    }
                }
                DB::table($table)->where('id', $row->id)->delete();
                break;
            }
        }
    }

    private function findConflictingRow(string $table, array $columns, object $row, int $target): ?object
    {
        $query = DB::table($table)->where('sub_grade_id', $target);

        foreach ($columns as $column) {
            if ($column === 'sub_grade_id') {
                continue;
            }

            // A NULL value does not collide with another nullable unique key.
            if ($row->$column === null) {
                return null;
            }

            $query->where($column, $row->$column);
        }

        return $query->first();
    }
}
