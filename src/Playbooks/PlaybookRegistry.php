<?php

namespace Subodh\SmartAiAssistant\Playbooks;

use Illuminate\Contracts\Container\Container;
use InvalidArgumentException;
use Subodh\SmartAiAssistant\Core\Contracts\RecordSource;

/**
 * The configured playbooks. Each is built when it is first needed.
 */
class PlaybookRegistry
{
    /** @var array<string, Playbook> */
    private array $built = [];

    /**
     * @param  array<string, array<string, mixed>>  $config  config('smart-ai-assistant.playbooks')
     */
    public function __construct(
        private readonly Container $container,
        private readonly array $config,
        private readonly bool $enabled,
    ) {
    }

    /**
     * @return list<Playbook>
     */
    public function all(): array
    {
        return $this->enabled ? array_map(fn ($name) => $this->build((string) $name), array_keys($this->config)) : [];
    }

    public function get(string $name): ?Playbook
    {
        return $this->enabled && isset($this->config[$name]) ? $this->build($name) : null;
    }

    private function build(string $name): Playbook
    {
        return $this->built[$name] ??= new Playbook($name, $this->source($name), $this->config[$name]);
    }

    private function source(string $name): RecordSource
    {
        $class = $this->config[$name]['source'] ?? SampleRecordSource::class;
        $source = $class === SampleRecordSource::class
            ? $this->container->make($class, ['samples' => (array) ($this->config[$name]['samples'] ?? [])])
            : $this->container->make($class);

        if (!$source instanceof RecordSource) {
            throw new InvalidArgumentException("Playbook {$name}: {$class} must implement " . RecordSource::class);
        }

        return $source;
    }
}
