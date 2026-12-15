<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/** Run with imports and other application writes stopped. */
class DeleteEmptySubGradesSeeder extends Seeder
{
    public function run(): void
    {
        $references = $this->findReferences();

        $deleted = DB::transaction(function () use ($references) {
            $subGrades = DB::table('sub_grades')->orderBy('id')->lockForUpdate()->get(['id']);
            $deleted = 0;

            foreach ($subGrades as $subGrade) {
                if ($this->hasRecords($subGrade->id, $references)) {
                    continue;
                }

                $deleted += DB::table('sub_grades')->where('id', $subGrade->id)->delete();
            }

            return $deleted;
        });

        $this->command?->info("Deleted {$deleted} empty sub-grades.");
    }

    private function findReferences(): array
    {
        $references = [];

        foreach (Schema::getTables() as $table) {
            $name = $table['name'];
            $columns = [];

            if (Schema::hasColumn($name, 'sub_grade_id')) {
                $columns[] = 'sub_grade_id';
            }

            // Also protect references that use a different column name.
            foreach (Schema::getForeignKeys($name) as $foreignKey) {
                if ($foreignKey['foreign_table'] !== 'sub_grades') {
                    continue;
                }

                if ($foreignKey['foreign_columns'] !== ['id'] || count($foreignKey['columns']) !== 1) {
                    throw new RuntimeException("Review the sub-grade reference in {$name} before deleting empty records.");
                }

                $columns[] = $foreignKey['columns'][0];
            }

            if ($columns) {
                $references[$name] = array_unique($columns);
            }
        }

        return $references;
    }

    private function hasRecords(int $subGradeId, array $references): bool
    {
        foreach ($references as $table => $columns) {
            foreach ($columns as $column) {
                if (DB::table($table)->where($column, $subGradeId)->exists()) {
                    return true;
                }
            }
        }

        return false;
    }
}
