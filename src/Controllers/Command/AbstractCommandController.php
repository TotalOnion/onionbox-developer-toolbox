<?php

namespace OnionWordpressDeveloperToolbox\Controllers\Command;

use \WP_CLI;
use OnionWordpressDeveloperToolbox\Controllers\AbstractController;
use OnionWordpressDeveloperToolbox\Exceptions\CliException;
use OnionWordpressDeveloperToolbox\Services\DatabaseService;
use OnionWordpressDeveloperToolbox\Services\HttpService;

abstract class AbstractCommandController extends AbstractController
{
    public const COMMAND_NAME             = '';
    protected const LOCAL_CONFIG_FILENAME = '.onionbox-config.json';

    protected const OUTPUT_FORMAT_JSON    = 'json';
    protected const OUTPUT_FORMAT_STDOUT  = 'stdout';
    protected const OUTPUT_FORMAT_DEFAULT = self::OUTPUT_FORMAT_STDOUT;
    protected const VALID_OUTPUT_FORMATS  = [self::OUTPUT_FORMAT_STDOUT, self::OUTPUT_FORMAT_JSON];

    protected const OUTPUT_AS_LOG         = 'log';
    protected const OUTPUT_AS_WARNING     = 'warning';
    protected const OUTPUT_AS_ERROR       = 'error';
    protected const OUTPUT_AS_NOTICE      = 'notice';
    protected const IS_FATAL              = true;

    protected ?DatabaseService $database_service;
    protected ?HttpService $http_service;

    protected bool $has_run            = false;
    protected string $environment_name = 'unknown';
    protected array $local_config      = [];
    protected array $flags             = [
        'format'  => self::OUTPUT_FORMAT_DEFAULT,
        'verbose' => false,
    ];
    protected array $json_output = [
        'command' => [],
        'i18n'    => [],
        'log'     => [],
        'stats'   => [
            'good'    => 0,
            'warning' => 0,
            'bad'     => 0,
            'notice'  => 0,
        ],
    ];

    /**
     * Initialize the class and set its properties.
     *
     * @param      string    $pluginName       The name of this plugin.
     * @param      string    $version    The version of this plugin.
     */
    public function __construct($pluginName, $version)
    {
        parent::__construct($pluginName, $version);
        if (! $this::COMMAND_NAME) {
            throw new CliException('Missing COMMAND_NAME class constant');
        }

        $this->database_service = new DatabaseService;
        $this->http_service     = new HttpService;
        $this->environment_name = $_ENV['PANTHEON_ENVIRONMENT'] ?? $_ENV['HTTP_HOST'] ?? $_SERVER['HTTP_HOST'] ?? (wp_parse_url(home_url(), PHP_URL_HOST) ?: 'unknown');

        $this->json_output['command'] = [
            'name'    => $this::COMMAND_NAME,
            'env'     => $this->environment_name,
            'version' => $version,
            'run_at'  => time(),
        ];

        $this->json_output['i18n'] = $this->database_service->fetch_i18n_info();
    }

    public function __invoke(array $args, array $flags): void
    {
        $this->load_local_config();

        if (! ($flags['ignore-local-config'] ?? false)) {
            $this->import_local_config_settings();
        }
        $this->flags = wp_parse_args($flags, $this->flags);

        // If you want very verbose, you gotta have verbose too.
        if ($this->flags['vverbose']) {
            $this->flags['verbose'] = true;
        }

        $this->has_run = true;
    }

    public function __destruct()
    {
        if (! $this->has_run) {
            return;
        }

        $this->json_output['command']['finished_at'] = time();
        $this->json_output['command']['flags']       = $this->flags;

        $this->send_report();

        if ($this->flags['format'] === self::OUTPUT_FORMAT_JSON) {
            echo json_encode($this->json_output) . PHP_EOL;
        }
    }

    public function register(): void
    {
        WP_CLI::add_command('onionbox ' . $this::COMMAND_NAME,  $this);
    }

    protected function import_local_config_settings(): void
    {
        $command_config = $this->local_config['tools'][$this::COMMAND_NAME] ?? null;
        if (! is_array($command_config) || ! is_array($command_config['flags'] ?? null)) {
            return;
        }

        $this->flags = array_merge($this->flags, $command_config['flags']);
        $this->output(self::OUTPUT_AS_LOG, sprintf('Found local config %s and imported settings.', $this::LOCAL_CONFIG_FILENAME));
    }

    /**
     * Look for config file ($this::LOCAL_CONFIG_FILENAME) in the folder hierarchy and load it if it exists
     */
    private function load_local_config(): void
    {
        $path_to_config = $this->find_config_path();
        if (! $path_to_config) {
            return;
        }

        $local_config = json_decode(file_get_contents($path_to_config), true);
        if (! $local_config || json_last_error() !== JSON_ERROR_NONE) {
            return;
        }

        if (! array_key_exists($this::COMMAND_NAME, $local_config['tools'] ?? [])) {
            return;
        }

        $this->local_config = $local_config;
        $this->set_local_environment_overrides();

        // Add the project info from the local config. If available.
        if ($this->local_config['project'] ?? false) {
            $this->json_output['project'] = $this->local_config['project'];
        }
    }

    private function set_local_environment_overrides(): void
    {
        if ($this->local_config['environments'][$this->environment_name]['base_url'] ?? false) {
            $this->http_service->set_base_url($this->local_config['environments'][$this->environment_name]['base_url']);
        }

        if ( is_array( $this->local_config['environments'][$this->environment_name]['headers'] ?? false ) ) {
            $this->http_service->set_default_headers(
                $this->local_config['environments'][$this->environment_name]['headers']
            );
        }
    }

    private function find_config_path(): ?string
    {
        $directory = realpath(__DIR__);

        while (true) {
            $candidate = $directory . DIRECTORY_SEPARATOR . $this::LOCAL_CONFIG_FILENAME;

            if (is_file($candidate)) {
                return $candidate;
            }

            $parent = dirname($directory);

            // dirname() returns the same path when the root is reached.
            if ($parent === $directory) {
                return null;
            }

            $directory = $parent;
        }
    }

    protected function validate_flags(): bool
    {
        if (! in_array($this->flags['format'], $this::VALID_OUTPUT_FORMATS)) {
            return false;
        }

        return true;
    }

    final protected function output(
        string $log_as,
        string $message,
        bool $is_fatal = false
    ): void {
        switch ($this->flags['format'] ?? self::OUTPUT_FORMAT_DEFAULT) {
            case self::OUTPUT_FORMAT_STDOUT: {
                    switch ($log_as) {
                        case self::OUTPUT_AS_NOTICE:
                        case self::OUTPUT_AS_LOG: {
                                WP_CLI::log($message);
                                break;
                            }
                        case self::OUTPUT_AS_WARNING: {
                                WP_CLI::warning($message);
                                break;
                            }
                        case self::OUTPUT_AS_ERROR: {
                                WP_CLI::error($message, $is_fatal);
                                break;
                            }
                    }
                    break;
                }
            case self::OUTPUT_FORMAT_JSON: {
                    $this->json_output['log'][] = sprintf('%s: %s', ucwords($log_as), $message);
                    if ($is_fatal) {
                        die;
                    }
                    break;
                }
        }
    }

    protected function stdout(string $message): void
    {
        WP_CLI::log($message);
    }

    /**
     * Send the output to a remote URL
     */
    private function send_report(): void
    {
        if (
            empty($this->local_config['reporting_url'])
            || $this->is_local_reporting_environment((string) $this->json_output['command']['env'])
        ) {
            return;
        }

        $args = [
            'headers' => ['Content-Type: application/json'],
            'body' => json_encode($this->json_output)
        ];

        $response = $this->http_service->post($this->local_config['reporting_url'], $args);

        // Save the response to the json_output as it is useful for debugging remote reporting issues
        $this->json_output['remote_reporting'] = [
            'http_code' => (int) wp_remote_retrieve_response_code($response),
            'body' => wp_remote_retrieve_body($response)
        ];
    }

    /**
     * Detect local environments where reporting should be suppressed.
     */
    private function is_local_reporting_environment( string $env ): bool {
        $env = strtolower( trim( $env ) );

        if ( in_array( $env, [ 'lando', 'local' ], true ) ) {
            return true;
        }

        // Valet-style hosts (e.g. somedomain.test)
        if ( preg_match( '/(^|\.)test(?::\d+)?$/', $env ) ) {
            return true;
        }

        return false;
    }
}
