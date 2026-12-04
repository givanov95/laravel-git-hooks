<?php

declare(strict_types=1);

namespace Givanov95\LaravelGitHooks\Tests;

use Givanov95\LaravelGitHooks\Tests\Concerns\RunsPreCommitHook;
use PHPUnit\Framework\TestCase;

/**
 * Step 4 of hooks/pre-commit: the test suite, one by one or, when the project opts in, in parallel.
 * `artisan` and `vendor/bin/paratest` are stubs that record how they were called and with what CPU
 * priority (nice value).
 */
final class PreCommitHookTestsTest extends TestCase
{
    use RunsPreCommitHook;

    protected function setUp(): void
    {
        $this->createProject();

        $this->write('artisan', "<?php\nfile_put_contents(__DIR__ . '/tests.log', 'artisan ' . implode(' ', array_slice(\$argv, 1)) . \"\\n\", FILE_APPEND);\nfile_put_contents(__DIR__ . '/nice.log', trim((string) shell_exec('ps -o ni= -p ' . getmypid() . ' 2>/dev/null || awk \\'{print \$19}\\' /proc/' . getmypid() . '/stat')) . \"\\n\", FILE_APPEND);\nexit((int) getenv('TESTS_EXIT'));\n");
        $this->write('.gitignore', "vendor/\nfixer.log\nfixer.env\ntests.log\nnice.log\n");
        $this->write('README.md', "# project\n");
        $this->git('add', '.');
        $this->git('commit', '-q', '-m', 'base');

        $this->write('README.md', "# changed\n");
        $this->git('add', 'README.md');
    }

    protected function tearDown(): void
    {
        $this->removeProject();
    }

    public function test_without_the_setting_the_tests_run_one_by_one(): void
    {
        $this->installParatest();
        $this->write('composer.json', "{\"name\": \"acme/app\"}\n");

        [$code, $output] = $this->tests();

        $this->assertSame(0, $code, $output);
        $this->assertSame(['artisan test'], $this->testRuns());
    }

    public function test_the_setting_runs_the_tests_in_parallel(): void
    {
        $this->installParatest();
        $this->optIn();

        [$code, $output] = $this->tests();

        $this->assertSame(0, $code, $output);
        $this->assertSame(['artisan test --parallel --processes=' . $this->defaultProcesses()], $this->testRuns());
    }

    public function test_a_failing_parallel_run_aborts_the_commit(): void
    {
        $this->installParatest();
        $this->optIn();

        [$code, $output] = $this->tests(['TESTS_EXIT' => '1']);

        $this->assertSame(1, $code, $output);
        $this->assertStringContainsString('tests failed', $output);
        $this->assertSame(['artisan test --parallel --processes=' . $this->defaultProcesses()], $this->testRuns());
    }

    public function test_without_paratest_the_setting_falls_back_to_one_by_one(): void
    {
        $this->optIn();

        [$code, $output] = $this->tests();

        $this->assertSame(0, $code, $output);
        $this->assertStringContainsString('brianium/paratest is not installed', $output);
        $this->assertSame(['artisan test'], $this->testRuns());
    }

    public function test_skip_parallel_runs_the_tests_one_by_one(): void
    {
        $this->installParatest();
        $this->optIn();

        [$code, $output] = $this->tests(['SKIP_PARALLEL' => '1']);

        $this->assertSame(0, $code, $output);
        $this->assertSame(['artisan test'], $this->testRuns());
    }

    public function test_without_artisan_the_parallel_run_uses_paratest(): void
    {
        unlink($this->project . '/artisan');
        $this->installParatest();
        $this->optIn();

        [$code, $output] = $this->tests();

        $this->assertSame(0, $code, $output);
        $this->assertSame(['paratest --processes=' . $this->defaultProcesses()], $this->testRuns());
        $this->assertSame(['19'], $this->niceValues());
    }

    public function test_a_setting_that_is_not_true_warns_and_runs_one_by_one(): void
    {
        $this->installParatest();
        $this->write('composer.json', "{\"extra\": {\"laravel-git-hooks\": {\"parallel\": \"true\"}}}\n");

        [$code, $output] = $this->tests();

        $this->assertSame(0, $code, $output);
        $this->assertStringContainsString('must be true', $output);
        $this->assertSame(['artisan test'], $this->testRuns());
    }

    public function test_false_runs_the_tests_one_by_one_without_a_warning(): void
    {
        $this->installParatest();
        $this->write('composer.json', "{\"extra\": {\"laravel-git-hooks\": {\"parallel\": false}}}\n");

        [$code, $output] = $this->tests();

        $this->assertSame(0, $code, $output);
        $this->assertStringNotContainsString('Warning', $output);
        $this->assertSame(['artisan test'], $this->testRuns());
    }

    public function test_a_failing_serial_run_aborts_the_commit(): void
    {
        [$code, $output] = $this->tests(['TESTS_EXIT' => '1']);

        $this->assertSame(1, $code, $output);
        $this->assertStringContainsString('tests failed', $output);
        $this->assertSame(['artisan test'], $this->testRuns());
    }

    public function test_without_artisan_and_the_setting_phpunit_runs_as_before(): void
    {
        unlink($this->project . '/artisan');
        $this->installParatest();
        $this->write('vendor/bin/phpunit', "#!/usr/bin/env bash\necho phpunit >> \"\$(dirname \"\$0\")/../../tests.log\"\n{ ps -o ni= -p \$\$ 2>/dev/null || awk '{print \$19}' /proc/\$\$/stat; } | tr -d ' ' >> \"\$(dirname \"\$0\")/../../nice.log\"\n");
        chmod($this->project . '/vendor/bin/phpunit', 0o755);

        [$code, $output] = $this->tests();

        $this->assertSame(0, $code, $output);
        $this->assertStringContainsString('Running tests (phpunit)...', $output);
        $this->assertSame(['phpunit'], $this->testRuns());
        $this->assertSame(['19'], $this->niceValues());
    }

    public function test_the_processes_setting_sets_the_number_of_processes(): void
    {
        $this->installParatest();
        $this->optIn(', "processes": 3');

        [$code, $output] = $this->tests();

        $this->assertSame(0, $code, $output);
        $this->assertStringContainsString('Running tests (php artisan test --parallel --processes=3)...', $output);
        $this->assertSame(['artisan test --parallel --processes=3'], $this->testRuns());
    }

    public function test_hook_processes_wins_over_the_setting(): void
    {
        $this->installParatest();
        $this->optIn(', "processes": 3');

        [$code, $output] = $this->tests(['HOOK_PROCESSES' => '5']);

        $this->assertSame(0, $code, $output);
        $this->assertSame(['artisan test --parallel --processes=5'], $this->testRuns());
    }

    public function test_a_processes_setting_that_is_not_a_positive_integer_warns_and_uses_half_the_cpus(): void
    {
        $this->installParatest();
        $this->optIn(', "processes": "4"');

        [$code, $output] = $this->tests();

        $this->assertSame(0, $code, $output);
        $this->assertStringContainsString('processes in composer.json must be a positive whole number', $output);
        $this->assertSame(['artisan test --parallel --processes=' . $this->defaultProcesses()], $this->testRuns());
    }

    public function test_zero_processes_warns_and_uses_half_the_cpus(): void
    {
        $this->installParatest();
        $this->optIn(', "processes": 0');

        [$code, $output] = $this->tests();

        $this->assertSame(0, $code, $output);
        $this->assertStringContainsString('must be a positive whole number', $output);
        $this->assertSame(['artisan test --parallel --processes=' . $this->defaultProcesses()], $this->testRuns());
    }

    public function test_hook_processes_with_a_leading_zero_is_accepted(): void
    {
        $this->installParatest();
        $this->optIn();

        [$code, $output] = $this->tests(['HOOK_PROCESSES' => '08']);

        $this->assertSame(0, $code, $output);
        $this->assertStringNotContainsString('Warning', $output);
        $this->assertSame(['artisan test --parallel --processes=8'], $this->testRuns());
    }

    public function test_hook_processes_of_zero_warns_and_is_ignored(): void
    {
        $this->installParatest();
        $this->optIn(', "processes": 3');

        [$code, $output] = $this->tests(['HOOK_PROCESSES' => '00']);

        $this->assertSame(0, $code, $output);
        $this->assertStringContainsString('HOOK_PROCESSES must be a positive whole number', $output);
        $this->assertSame(['artisan test --parallel --processes=3'], $this->testRuns());
    }

    public function test_an_invalid_hook_processes_warns_and_falls_back_to_the_setting(): void
    {
        $this->installParatest();
        $this->optIn(', "processes": 3');

        [$code, $output] = $this->tests(['HOOK_PROCESSES' => 'all']);

        $this->assertSame(0, $code, $output);
        $this->assertStringContainsString('HOOK_PROCESSES must be a positive whole number', $output);
        $this->assertSame(['artisan test --parallel --processes=3'], $this->testRuns());
    }

    public function test_the_processes_setting_reaches_paratest_without_artisan(): void
    {
        unlink($this->project . '/artisan');
        $this->installParatest();
        $this->optIn(', "processes": 3');

        [$code, $output] = $this->tests();

        $this->assertSame(0, $code, $output);
        $this->assertSame(['paratest --processes=3'], $this->testRuns());
    }

    public function test_the_parallel_run_is_at_the_lowest_cpu_priority(): void
    {
        $this->installParatest();
        $this->optIn();

        [$code, $output] = $this->tests();

        $this->assertSame(0, $code, $output);
        $this->assertSame(['19'], $this->niceValues());
    }

    public function test_the_serial_run_is_at_the_lowest_cpu_priority(): void
    {
        [$code, $output] = $this->tests();

        $this->assertSame(0, $code, $output);
        $this->assertSame(['artisan test'], $this->testRuns());
        $this->assertSame(['19'], $this->niceValues());
    }

    private function optIn(string $more = ''): void
    {
        $this->write('composer.json', "{\"extra\": {\"laravel-git-hooks\": {\"parallel\": true{$more}}}}\n");
    }

    /**
     * What the hook picks without a setting: half the CPUs, at least 1.
     */
    private function defaultProcesses(): int
    {
        $cpus = (int) trim((string) shell_exec('nproc 2>/dev/null || getconf _NPROCESSORS_ONLN 2>/dev/null || sysctl -n hw.ncpu 2>/dev/null'));

        return max(1, intdiv($cpus, 2));
    }

    /**
     * The nice value of each test run (artisan, paratest or phpunit stub).
     *
     * @return array<int, string>
     */
    private function niceValues(): array
    {
        $log = $this->project . '/nice.log';

        return is_file($log) ? explode("\n", rtrim((string) file_get_contents($log), "\n")) : [];
    }

    private function installParatest(): void
    {
        $this->write('vendor/bin/paratest', "#!/usr/bin/env bash\necho \"paratest\$([ \$# -gt 0 ] && echo \" \$*\")\" >> \"\$(dirname \"\$0\")/../../tests.log\"\n{ ps -o ni= -p \$\$ 2>/dev/null || awk '{print \$19}' /proc/\$\$/stat; } | tr -d ' ' >> \"\$(dirname \"\$0\")/../../nice.log\"\n");
        chmod($this->project . '/vendor/bin/paratest', 0o755);
    }

    /**
     * @return array<int, string>
     */
    private function testRuns(): array
    {
        $log = $this->project . '/tests.log';

        return is_file($log) ? explode("\n", rtrim((string) file_get_contents($log), "\n")) : [];
    }

    /**
     * Only the test step: the build and php-cs-fixer are out of the picture.
     *
     * @param  array<string, string>  $env
     * @return array{0: int, 1: string}
     */
    private function tests(array $env = []): array
    {
        return $this->runHook($env + ['SKIP_TESTS' => '0', 'SKIP_CSFIXER' => '1']);
    }
}
