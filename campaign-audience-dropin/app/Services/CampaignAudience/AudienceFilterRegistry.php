<?php

namespace App\Services\CampaignAudience;

use App\Services\CampaignAudience\Contracts\AudienceFilter;
use Illuminate\Contracts\Container\Container;
use InvalidArgumentException;

class AudienceFilterRegistry
{
    /** @var array<string, AudienceFilter> */
    protected array $filters = [];

    public function __construct(protected Container $app)
    {
    }

    /**
     * @param  list<class-string<AudienceFilter>>  $filterClasses
     */
    public function registerMany(array $filterClasses): void
    {
        foreach ($filterClasses as $class) {
            $this->register($class);
        }
    }

    /**
     * @param  class-string<AudienceFilter>  $filterClass
     */
    public function register(string $filterClass): void
    {
        /** @var AudienceFilter $instance */
        $instance = $this->app->make($filterClass);
        $this->filters[$instance->key()] = $instance;
    }

    public function get(string $key): ?AudienceFilter
    {
        return $this->filters[$key] ?? null;
    }

    /**
     * @return array<string, AudienceFilter>
     */
    public function all(): array
    {
        return $this->filters;
    }

    /**
     * @return list<array{key:string,label:string,ui_type:string,enabled:bool}>
     */
    public function schema(): array
    {
        $out = [];
        foreach ($this->filters as $filter) {
            $out[] = [
                'key' => $filter->key(),
                'label' => $filter->label(),
                'ui_type' => $filter->uiType(),
                'enabled' => $filter->enabled(),
            ];
        }

        return $out;
    }

    public function require(string $key): AudienceFilter
    {
        $filter = $this->get($key);
        if (! $filter) {
            throw new InvalidArgumentException("Unknown audience filter [{$key}]");
        }

        return $filter;
    }
}
