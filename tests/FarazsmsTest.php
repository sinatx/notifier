<?php

namespace Sinarajabpour1998\Notifier\Tests;

use PHPUnit\Framework\TestCase;
use Sinarajabpour1998\Notifier\Drivers\Farazsms;

class FarazsmsTestDriver extends Farazsms
{
    public $information = [];
    public $mobile = '09120000000';
    public $messageText = 'Test message text';
    public $logged = [];

    public function getInformation()
    {
        return $this->information;
    }

    protected function setUser()
    {
        $this->user = (object) ['mobile' => $this->mobile];
    }

    protected function set_sms_template()
    {
        $this->original_template = $this->messageText;
        $this->template = $this->messageText;
    }

    public function save_sms_log($method, $sms_text, $reciver, $status)
    {
        $this->logged = [
            'method' => $method,
            'sms_text' => $sms_text,
            'reciver' => $reciver,
            'status' => $status,
        ];
        return [
            'status' => 200
        ];
    }
}

class FarazsmsTest extends TestCase
{
    private static $port;
    private static $process;
    private static $pipes = [];
    private static $captureFile;

    public static function setUpBeforeClass(): void
    {
        self::$captureFile = sys_get_temp_dir() . '/farazsms-capture-' . getmypid() . '.json';
        self::$port = self::findFreePort();
        $router = __DIR__ . '/mock/farazsms-router.php';
        $descriptorSpec = [
            0 => ['pipe', 'r'],
            1 => ['file', '/dev/null', 'w'],
            2 => ['file', '/dev/null', 'w'],
        ];
        $env = [];
        foreach ($_SERVER as $key => $value) {
            if (is_string($value)) {
                $env[$key] = $value;
            }
        }
        foreach ($_ENV as $key => $value) {
            if (is_string($value)) {
                $env[$key] = $value;
            }
        }
        $env['FARAZSMS_CAPTURE'] = self::$captureFile;
        self::$process = proc_open(
            ['php', '-S', '127.0.0.1:' . self::$port, $router],
            $descriptorSpec,
            self::$pipes,
            null,
            $env
        );
        self::waitForServer();
    }

    public static function tearDownAfterClass(): void
    {
        if (is_resource(self::$process)) {
            proc_terminate(self::$process);
            proc_close(self::$process);
        }
        if (is_file(self::$captureFile)) {
            unlink(self::$captureFile);
        }
    }

    protected function setUp(): void
    {
        if (is_file(self::$captureFile)) {
            unlink(self::$captureFile);
        }
    }

    public function testSimpleSmsPostsExpectedUrlHeaderAndPayload()
    {
        $driver = $this->makeDriver();
        $result = $driver->send(0, 1, [], [
            'method' => 'simple',
            'receiver' => '09120000000',
        ]);

        $capture = $this->readCapture();
        $headers = $this->normalizeHeaders($capture['headers']);

        $this->assertSame('POST', $capture['method']);
        $this->assertSame('/ws/v1/sms/simple', $capture['uri']);
        $this->assertSame('test-farazsms-api-key', $headers['api-key']);
        $this->assertTrue($this->headerNameExists($capture['headers'], 'Api-Key'));
        $this->assertStringContainsString('application/json', $headers['content-type']);
        $this->assertStringContainsString('application/json', $headers['accept']);
        $this->assertSame([
            'text' => 'Test message text',
            'recipients' => ['09120000000'],
            'line_number' => '3000505',
            'number_format' => 'english',
        ], $capture['body']);
        $this->assertSame('success', $result->status);
        $this->assertSame('', $result->message);
        $this->assertSame('success', $driver->logged['status']);
    }

    public function testPatternOtpSmsPostsExpectedUrlHeaderAndPayload()
    {
        $driver = $this->makeDriver();
        $result = $driver->send(0, 1, [
            'param1' => '12345',
            'param2' => 'Sina',
        ], [
            'method' => 'otp',
            'receiver' => '09120000000',
            'farazsms_pattern_code' => 'PATTERNCODE1',
            'hasPassword' => 'yes',
        ]);

        $capture = $this->readCapture();
        $headers = $this->normalizeHeaders($capture['headers']);

        $this->assertSame('POST', $capture['method']);
        $this->assertSame('/ws/v1/sms/pattern', $capture['uri']);
        $this->assertSame('test-farazsms-api-key', $headers['api-key']);
        $this->assertTrue($this->headerNameExists($capture['headers'], 'Api-Key'));
        $this->assertStringContainsString('application/json', $headers['content-type']);
        $this->assertStringContainsString('application/json', $headers['accept']);
        $this->assertSame([
            'code' => 'PATTERNCODE1',
            'attributes' => [
                'var1' => '12345',
                'var2' => 'Sina',
            ],
            'recipient' => '09120000000',
            'line_number' => '3000505',
            'number_format' => 'english',
        ], $capture['body']);
        $this->assertSame('success', $result->status);
        $this->assertSame('otp', $driver->logged['method']);
    }

    public function testPatternMethodUsesCustomAttributesWhenProvided()
    {
        $driver = $this->makeDriver();
        $driver->send(0, 1, [
            'param1' => '12345',
        ], [
            'method' => 'pattern',
            'receiver' => '09120000000',
            'farazsms_pattern_code' => 'PATTERNCODE1',
            'attributes' => [
                'code' => '12345',
            ],
        ]);

        $capture = $this->readCapture();
        $this->assertSame('/ws/v1/sms/pattern', $capture['uri']);
        $this->assertSame(['code' => '12345'], $capture['body']['attributes']);
        $this->assertSame('09120000000', $capture['body']['recipient']);
    }

    public function testPatternRequiresPatternCode()
    {
        $this->expectException(\ErrorException::class);
        $this->expectExceptionMessage("you must have 'farazsms_pattern_code' key in your options");

        $driver = $this->makeDriver();
        $driver->send(0, 1, [
            'param1' => '12345',
        ], [
            'method' => 'otp',
            'receiver' => '09120000000',
        ]);
    }

    private function makeDriver()
    {
        $driver = new FarazsmsTestDriver('farazsms');
        $driver->information = [
            'api_key' => 'test-farazsms-api-key',
            'api_url' => 'http://127.0.0.1:' . self::$port,
            'line_number' => '3000505',
        ];
        return $driver;
    }

    private function readCapture()
    {
        $this->assertFileExists(self::$captureFile);
        $capture = json_decode(file_get_contents(self::$captureFile), true);
        $this->assertIsArray($capture);
        return $capture;
    }

    private function normalizeHeaders(array $headers)
    {
        $normalized = [];
        foreach ($headers as $name => $value) {
            $normalized[strtolower($name)] = $value;
        }
        return $normalized;
    }

    private function headerNameExists(array $headers, $expected)
    {
        foreach (array_keys($headers) as $name) {
            if ($name === $expected) {
                return true;
            }
        }
        return false;
    }

    private static function findFreePort()
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
        if ($socket === false) {
            throw new \RuntimeException('Unable to allocate a free port: ' . $errstr);
        }
        $name = stream_socket_get_name($socket, false);
        fclose($socket);
        return (int) substr(strrchr($name, ':'), 1);
    }

    private static function waitForServer()
    {
        $deadline = microtime(true) + 5;
        while (microtime(true) < $deadline) {
            $connection = @fsockopen('127.0.0.1', self::$port, $errno, $errstr, 0.2);
            if ($connection) {
                fclose($connection);
                return;
            }
            usleep(50000);
        }
        throw new \RuntimeException('Faraz SMS mock HTTP server did not start.');
    }
}
