<?php

namespace Tests\Unit;

use Codeception\Test\Unit;

/**
 * Runs the shared targets with the Phing version installed by Composer against a
 * throwaway copy of tests/_data/app and checks the files they produce.
 */
class PhingTargetsTest extends Unit
{
    /** @var string */
    private $root;

    /** @var string */
    private $work;

    /** @var string */
    private $app;

    /** @var string */
    private $output = '';

    protected function _before()
    {
        $this->root = dirname(__DIR__, 2);
        $this->work = sys_get_temp_dir() . '/phing-service-' . bin2hex(random_bytes(6));
        $this->app = $this->work . '/app';

        // Fresh sample project wired to this checkout like a Composer install.
        mkdir($this->work);
        $this->shell('cp -R ' . escapeshellarg($this->root . '/tests/_data/app') . ' ' . escapeshellarg($this->app));
        mkdir($this->app . '/vendor/fei', 0777, true);
        symlink($this->root, $this->app . '/vendor/fei/phing-service');
        symlink($this->root . '/vendor/bin', $this->app . '/vendor/bin');
    }

    protected function _after()
    {
        $this->shell('rm -rf ' . escapeshellarg($this->work));
    }

    public function testLocalSetupSystem()
    {
        $this->phing($this->app, '-f phing.xml local-setup-system');

        $config = file_get_contents($this->app . '/config/local/db.php');
        $this->assertStringContainsString("'host' => 'db_host'", $config, 'tokens replaced in php config');
        $this->assertStringContainsString("'user' => 'override_user'", $config, 'settings_local.override.ini wins');
        $this->assertStringContainsString("'enabled' => true", $config, 'boolean property kept as text');
        $this->assertStringContainsString("'price' => '\$10'", $config, 'dollar sign left untouched');
        $this->assertStringContainsString('"host": "db_host"', file_get_contents($this->app . '/config/local/api.json'));
        $this->assertStringContainsString('host="db_host"', file_get_contents($this->app . '/config/local/services.xml'));
        $this->assertSame([], glob($this->app . '/config/local/*.dist'), 'no .dist left in config/local');
        $this->assertSame(
            "-----BEGIN RSA PRIVATE KEY-----\nAAAA\nBBBB\nCCCC\n-----END RSA PRIVATE KEY-----",
            file_get_contents($this->app . '/config/local/keys/connect.key'),
            'connect key written'
        );

        // The target can be run twice.
        $this->phing($this->app, '-f phing.xml local-setup-system');
    }

    public function testSetupSystem()
    {
        mkdir($this->app . '/config/local', 0777, true);
        $this->phing($this->app, '-f phing.xml setup-system');

        $this->assertStringContainsString(
            "'host' => 'db_host'",
            file_get_contents($this->app . '/config/local/db.php')
        );
    }

    public function testSetupAcceptanceThenWithoutAcceptance()
    {
        $this->phing($this->app, '-f phing.xml setup-acceptance');
        $this->assertSame(
            "url: http://app_php\npublic: http://qa.app.local\ndsn: 'mysql:host=app_mysql;dbname=app'\nqueue: app_beanstalk\n",
            file_get_contents($this->app . '/tests/api.suite.yml')
        );

        $this->phing($this->app, '-f phing.xml without-acceptance');
        $this->assertFileDoesNotExist($this->app . '/tests/api.suite.yml');
        $this->assertFileExists($this->app . '/tests/unit.suite.yml');
    }

    public function testPrepareBehatAndDredd()
    {
        $this->phing($this->app, '-f phing.xml prepare-behat prepare-dredd');

        $this->assertSame(
            'base_url: http://qa.app.local debug: false',
            trim(file_get_contents($this->app . '/behat.yml'))
        );
        $this->assertSame(
            'endpoint: http://qa.app.local key: dummy-apiary-key',
            trim(file_get_contents($this->app . '/dredd.yml'))
        );
    }

    public function testHelp()
    {
        $this->phing($this->app, '-f phing.xml help');
    }

    public function testCleanBuild()
    {
        $this->phing($this->app, '-f phing.xml clean-build');

        foreach (['data', 'tests', 'codeception.yml', 'grumphp.yml'] as $path) {
            $this->assertFileDoesNotExist($this->app . '/' . $path, $path . ' removed');
        }
        $this->assertFileDoesNotExist($this->app . '/src/extra.suite.yml.dist');
        $this->assertFileExists($this->app . '/src/keep.php');
    }

    public function testInitProject()
    {
        $init = $this->work . '/init';
        mkdir($init . '/app/config', 0777, true);
        mkdir($init . '/tests');
        mkdir($init . '/vendor/fei', 0777, true);
        symlink($this->root, $init . '/vendor/fei/phing-service');
        file_put_contents($init . '/app/config/db.php', '<?php return [];');
        file_put_contents($init . '/tests/api.suite.yml', 'actor: ApiTester');

        // No input: every question takes its default answer.
        $this->phing(
            $init,
            '-f vendor/fei/phing-service/initProject.xml ' . escapeshellarg('-Dproject.basedir=' . $init) . ' init-project'
        );

        $this->assertStringContainsString(
            'vendor/fei/phing-service/setup-system.xml',
            file_get_contents($init . '/phing.xml')
        );
        $this->assertStringContainsString(
            "qaDatabase=project_mysql\n",
            file_get_contents($init . '/settings_local.ini') . "\n"
        );
        $this->assertFileExists($init . '/app/config/db.php.dist');
        $this->assertFileExists($init . '/tests/api.suite.yml.dist');
    }

    /**
     * Runs Phing in $dir and fails unless the build finishes.
     */
    private function phing($dir, $arguments)
    {
        $command = 'cd ' . escapeshellarg($dir) . ' && '
            . escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($this->root . '/vendor/bin/phing')
            . ' ' . $arguments . ' </dev/null 2>&1';
        exec($command, $lines, $status);
        $this->output = implode("\n", $lines);

        $this->assertSame(0, $status, $this->output);
        $this->assertStringContainsString('BUILD FINISHED', $this->output);
    }

    private function shell($command)
    {
        exec($command . ' 2>&1', $lines, $status);
        $this->assertSame(0, $status, implode("\n", $lines));
    }
}
