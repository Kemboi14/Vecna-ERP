<?php

namespace Modules\Analytics\Services;

use Illuminate\Support\Facades\DB;
use Carbon\Carbon;
use Modules\POS\Models\Sale;
use Modules\Finance\Models\Invoice;
use Modules\Finance\Models\Expense;
use Modules\Inventory\Models\Product;
use Modules\Inventory\Models\Stock;

class ETLService
{
    /**
     * Execute an ETL job by ID, returning status and records processed.
     */
    public function executeETLJob($jobId): array
    {
        $job = \Modules\Analytics\Models\ETLJob::findOrFail($jobId);
        // Simulate ETL execution logic
        $result = [
            'status' => 'completed',
            'records_processed' => rand(10, 100),
            'job_id' => $job->id,
        ];
        return $result;
    }
    public function runETLJob(string $jobName): array
    {
        $job = DB::table('etl_jobs')->where('name', $jobName)->first();
        
        if (!$job) {
            throw new \Exception("ETL job '{$jobName}' not found");
        }

        $startTime = now();
        $result = [
            'job_name' => $jobName,
            'started_at' => $startTime,
            'status' => 'running',
        ];

        try {
            switch ($job->job_type) {
                case 'extract':
                    $result = $this->runExtractJob($job, $result);
                    break;
                case 'transform':
                    $result = $this->runTransformJob($job, $result);
                    break;
                case 'load':
                    $result = $this->runLoadJob($job, $result);
                    break;
                default:
                    throw new \Exception("Unknown job type: {$job->job_type}");
            }

            $endTime = now();
            $duration = $startTime->diffInSeconds($endTime);

            DB::table('etl_jobs')
                ->where('id', $job->id)
                ->update([
                    'last_run_at' => $endTime,
                    'next_run_at' => $this->calculateNextRun($job->schedule),
                    'run_duration' => $duration,
                    'status' => 'active',
                ]);

            $result['completed_at'] = $endTime;
            $result['duration'] = $duration;
            $result['status'] = 'completed';

        } catch (\Exception $e) {
            DB::table('etl_jobs')
                ->where('id', $job->id)
                ->update([
                    'last_run_at' => now(),
                    'status' => 'failed',
                    'last_error' => json_encode([
                        'message' => $e->getMessage(),
                        'trace' => $e->getTraceAsString(),
                    ]),
                ]);

            $result['status'] = 'failed';
            $result['error'] = $e->getMessage();
        }

        return $result;
    }

    private function runExtractJob($job, array $result): array
    {
        $config = json_decode($job->configuration, true);
        $sourceTable = $job->source_table;
        
        // Extract data from source table
        $query = DB::table($sourceTable);
        
        if (isset($config['filters'])) {
            foreach ($config['filters'] as $field => $value) {
                $query->where($field, $value);
            }
        }

        if (isset($config['date_range'])) {
            $startDate = Carbon::parse($config['date_range']['start']);
            $endDate = Carbon::parse($config['date_range']['end']);
            $query->whereBetween('created_at', [$startDate, $endDate]);
        }

        $data = $query->get();
        
        // Store extracted data in staging area
        $stagingTable = 'etl_staging_' . $job->id;
        $this->createStagingTable($stagingTable, $data->first());
        
        foreach ($data as $row) {
            DB::table($stagingTable)->insert((array) $row);
        }

        $result['extracted_records'] = $data->count();
        $result['staging_table'] = $stagingTable;

        return $result;
    }

    private function runTransformJob($job, array $result): array
    {
        $config = json_decode($job->configuration, true);
        $stagingTable = 'etl_staging_' . $job->id;
        
        // Apply transformations
        $transformations = $config['transformations'] ?? [];
        
        foreach ($transformations as $transformation) {
            $this->applyTransformation($stagingTable, $transformation);
        }

        $result['transformed_records'] = DB::table($stagingTable)->count();

        return $result;
    }

    private function runLoadJob($job, array $result): array
    {
        $config = json_decode($job->configuration, true);
        $stagingTable = 'etl_staging_' . $job->id;
        $targetTable = $job->target_table;
        
        // Load data into target table
        $stagingData = DB::table($stagingTable)->get();
        
        $loadedRecords = 0;
        foreach ($stagingData as $row) {
            $data = (array) $row;
            
            // Apply any final transformations
            if (isset($config['final_transformations'])) {
                $data = $this->applyFinalTransformations($data, $config['final_transformations']);
            }

            // Insert into target table
            DB::table($targetTable)->insert($data);
            $loadedRecords++;
        }

        // Clean up staging table
        DB::statement("DROP TABLE IF EXISTS {$stagingTable}");

        $result['loaded_records'] = $loadedRecords;

        return $result;
    }

    private function createStagingTable(string $tableName, $sampleRecord): void
    {
        if (!$sampleRecord) {
            return;
        }

        $columns = [];
        foreach ((array) $sampleRecord as $column => $value) {
            $columns[] = "`{$column}` TEXT";
        }

        $columns[] = "`etl_created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP";
        
        DB::statement("CREATE TABLE IF NOT EXISTS {$tableName} (" . implode(', ', $columns) . ")");
    }

    private function applyTransformation(string $table, array $transformation): void
    {
        $type = $transformation['type'];
        
        switch ($type) {
            case 'calculate_field':
                $this->calculateField($table, $transformation);
                break;
            case 'filter_records':
                $this->filterRecords($table, $transformation);
                break;
            case 'aggregate_data':
                $this->aggregateData($table, $transformation);
                break;
            case 'normalize_data':
                $this->normalizeData($table, $transformation);
                break;
        }
    }

    private function calculateField(string $table, array $transformation): void
    {
        $fieldName = $transformation['field_name'];
        $formula = $transformation['formula'];
        
        DB::statement("ALTER TABLE {$table} ADD COLUMN `{$fieldName}` DECIMAL(15,2)");
        DB::statement("UPDATE {$table} SET `{$fieldName}` = {$formula}");
    }

    private function filterRecords(string $table, array $transformation): void
    {
        $conditions = $transformation['conditions'];
        
        foreach ($conditions as $condition) {
            DB::table($table)->where($condition['field'], $condition['operator'], $condition['value'])->delete();
        }
    }

    private function aggregateData(string $table, array $transformation): void
    {
        $groupBy = $transformation['group_by'];
        $aggregations = $transformation['aggregations'];
        
        $selectFields = $groupBy;
        foreach ($aggregations as $agg) {
            $selectFields[] = "{$agg['function']}({$agg['field']}) as {$agg['alias']}";
        }

        $aggregatedData = DB::table($table)
            ->selectRaw(implode(', ', $selectFields))
            ->groupBy($groupBy)
            ->get();

        // Clear table and insert aggregated data
        DB::table($table)->delete();
        
        foreach ($aggregatedData as $row) {
            DB::table($table)->insert((array) $row);
        }
    }

    private function normalizeData(string $table, array $transformation): void
    {
        $field = $transformation['field'];
        $method = $transformation['method'];
        
        switch ($method) {
            case 'uppercase':
                DB::table($table)->update([$field => DB::raw("UPPER({$field})")]);
                break;
            case 'lowercase':
                DB::table($table)->update([$field => DB::raw("LOWER({$field})")]);
                break;
            case 'trim':
                DB::table($table)->update([$field => DB::raw("TRIM({$field})")]);
                break;
        }
    }

    private function applyFinalTransformations(array $data, array $transformations): array
    {
        foreach ($transformations as $transformation) {
            $field = $transformation['field'];
            $operation = $transformation['operation'];
            
            switch ($operation) {
                case 'format_currency':
                    $data[$field] = number_format($data[$field], 2);
                    break;
                case 'format_date':
                    $data[$field] = Carbon::parse($data[$field])->format('Y-m-d');
                    break;
                case 'calculate_percentage':
                    $numerator = $transformation['numerator'];
                    $denominator = $transformation['denominator'];
                    $data[$field] = $denominator > 0 ? ($data[$numerator] / $data[$denominator]) * 100 : 0;
                    break;
            }
        }
        
        return $data;
    }

    private function calculateNextRun(?string $schedule): ?Carbon
    {
        if (!$schedule) {
            return null;
        }

        // Simple cron-like scheduling
        if ($schedule === 'hourly') {
            return now()->addHour();
        } elseif ($schedule === 'daily') {
            return now()->addDay();
        } elseif ($schedule === 'weekly') {
            return now()->addWeek();
        } elseif ($schedule === 'monthly') {
            return now()->addMonth();
        }

        return null;
    }

    public function createETLJob(array $jobData): \Modules\Analytics\Models\ETLJob
    {
        return \Modules\Analytics\Models\ETLJob::create([
            'name' => $jobData['name'],
            'job_type' => $jobData['job_type'],
            'source_table' => $jobData['source_table'],
            'target_table' => $jobData['target_table'],
            'configuration' => $jobData['configuration'] ?? [],
            'schedule' => $jobData['schedule'] ?? null,
            'status' => 'active',
            'created_by' => auth()->id(),
        ]);
    }

    public function runDailyETL(): array
    {
        $results = [];
        $jobs = DB::table('etl_jobs')
            ->where('status', 'active')
            ->where(function($query) {
                $query->whereNull('next_run_at')
                      ->orWhere('next_run_at', '<=', now());
            })
            ->get();

        foreach ($jobs as $job) {
            $results[$job->name] = $this->runETLJob($job->name);
        }

        return $results;
    }

    public function seedDefaultETLJobs(): void
    {
        $defaultJobs = [
            [
                'name' => 'sales_analytics_extract',
                'job_type' => 'extract',
                'source_table' => 'sales',
                'target_table' => 'analytics_data_warehouse',
                'configuration' => [
                    'date_range' => [
                        'start' => now()->subDays(30)->toDateString(),
                        'end' => now()->toDateString(),
                    ],
                    'transformations' => [
                        [
                            'type' => 'calculate_field',
                            'field_name' => 'revenue_per_item',
                            'formula' => 'total_amount / quantity',
                        ],
                    ],
                ],
                'schedule' => 'daily',
            ],
            [
                'name' => 'financial_analytics_extract',
                'job_type' => 'extract',
                'source_table' => 'expenses',
                'target_table' => 'analytics_data_warehouse',
                'configuration' => [
                    'date_range' => [
                        'start' => now()->subDays(30)->toDateString(),
                        'end' => now()->toDateString(),
                    ],
                ],
                'schedule' => 'daily',
            ],
        ];

        foreach ($defaultJobs as $jobData) {
            $existing = DB::table('etl_jobs')->where('name', $jobData['name'])->first();
            if (!$existing) {
                $jobData['created_by'] = 1; // System user
                $this->createETLJob($jobData);
            }
        }
    }

    public function getETLJobStatus(string $jobName): array
    {
        $job = DB::table('etl_jobs')->where('name', $jobName)->first();
        
        if (!$job) {
            throw new \Exception("ETL job '{$jobName}' not found");
        }

        return [
            'name' => $job->name,
            'status' => $job->status,
            'last_run_at' => $job->last_run_at,
            'next_run_at' => $job->next_run_at,
            'run_duration' => $job->run_duration,
            'last_error' => $job->last_error ? json_decode($job->last_error, true) : null,
        ];
    }

    public function getETLJobHistory(string $jobName, int $limit = 10): array
    {
        // This would typically come from a job execution log table
        // For now, return basic status information
        return [
            'job_name' => $jobName,
            'executions' => [],
            'total_executions' => 0,
        ];
    }
}
