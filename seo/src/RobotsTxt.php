<?php
namespace Seo;

/**
 * Minimal robots.txt parser: groups for our user agent (or *), Allow/Disallow with * and $,
 * longest-match wins (Google semantics), plus Sitemap lines.
 */
class RobotsTxt
{
    /** @var array<int,array{allow:bool,pattern:string}> */
    private array $rules = [];
    /** @var string[] */
    public array $sitemaps = [];
    public bool $exists;
    public string $raw;
    /** Crawl-delay in seconds for our group (or *), if declared. */
    public ?float $crawlDelay = null;

    public function __construct(string $content, bool $exists = true, string $agent = 'seoanalyzerbot')
    {
        $this->exists = $exists;
        $this->raw = $content;
        $groups = [];
        $delays = [];
        $currentAgents = [];
        $lastWasAgent = false;
        foreach (preg_split('/\r\n|\r|\n/', $content) as $line) {
            $line = trim(preg_replace('/#.*/', '', $line));
            if ($line === '' || !str_contains($line, ':')) {
                continue;
            }
            [$key, $value] = array_map('trim', explode(':', $line, 2));
            $key = strtolower($key);
            if ($key === 'sitemap') {
                $this->sitemaps[] = $value;
                continue;
            }
            if ($key === 'user-agent') {
                if (!$lastWasAgent) {
                    $currentAgents = [];
                }
                $currentAgents[] = strtolower($value);
                $lastWasAgent = true;
                continue;
            }
            $lastWasAgent = false;
            if ($key === 'crawl-delay' && is_numeric($value)) {
                foreach ($currentAgents as $ua) {
                    $delays[$ua] = (float) $value;
                }
            }
            if ($key === 'allow' || $key === 'disallow') {
                foreach ($currentAgents as $ua) {
                    $groups[$ua][] = ['allow' => $key === 'allow', 'pattern' => $value];
                }
            }
        }
        $this->rules = $groups[$agent] ?? $groups['*'] ?? [];
        $this->crawlDelay = $delays[$agent] ?? $delays['*'] ?? null;
    }

    public function isAllowed(string $url): bool
    {
        $p = parse_url($url);
        $path = ($p['path'] ?? '/') . (isset($p['query']) ? '?' . $p['query'] : '');
        $best = null;
        $bestLen = -1;
        foreach ($this->rules as $rule) {
            if ($rule['pattern'] === '') {
                continue; // "Disallow:" with no value allows everything
            }
            if ($this->matches($rule['pattern'], $path)) {
                $len = strlen($rule['pattern']);
                if ($len > $bestLen || ($len === $bestLen && $rule['allow'])) {
                    $best = $rule['allow'];
                    $bestLen = $len;
                }
            }
        }
        return $best ?? true;
    }

    public function blocksEverything(): bool
    {
        return !$this->isAllowed('https://x/') && !$this->isAllowed('https://x/any-page');
    }

    private function matches(string $pattern, string $path): bool
    {
        $anchored = str_ends_with($pattern, '$');
        $pattern = rtrim($pattern, '$');
        $regex = '#^' . str_replace('\*', '.*', preg_quote($pattern, '#')) . ($anchored ? '$' : '') . '#';
        return (bool) preg_match($regex, $path);
    }
}
