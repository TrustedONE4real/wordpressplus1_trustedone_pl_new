<?php

class FactChecker
{
    private array $blacklist;
    private OpenAIClient $openai;
    private Logger $logger;
    private array $trustedDomains = [
        'bbc.com',
        'aljazeera.com',
        'theguardian.com',
        'fastcompany.com',
        'inc42.com',
        'nme.com',
        'politico.eu',
        'politico.com',
        'propublica.org',
        'foreignaffairs.com',
        'news.un.org',
        'cleanenergywire.org',
        'feeds.skynews.com',
        'skynews.com',
        'techpoint.africa',
        'sciencealert.com',
        'espn.com',
        'harpersbazaar.com'
    ];

    public function __construct(string $blacklistFile, OpenAIClient $openai, Logger $logger)
    {
        if (!is_file($blacklistFile)) {
            throw new InvalidArgumentException('Blacklist file not found: ' . $blacklistFile);
        }

        $data = json_decode(file_get_contents($blacklistFile), true);
        if (!is_array($data)) {
            throw new RuntimeException('Invalid blacklist structure');
        }

        $this->blacklist = $data;
        $this->openai = $openai;
        $this->logger = $logger;
    }

    public function check(array $article): array
    {
        $errors = [];
        $warnings = [];
        $title = $article['title'] ?? '';
        $content = ($title . ' ' . ($article['description'] ?? ''));
        $contentLower = mb_strtolower($content);

        $errors = array_merge($errors, $this->checkBlacklist($contentLower));
        $errors = array_merge($errors, $this->checkPlaceholders($contentLower));
        $warnings = array_merge($warnings, $this->checkHallucinations($contentLower));
        $errors = array_merge($errors, $this->verifyDate($article['pubDate'] ?? ''));
        $errors = array_merge($errors, $this->checkSatireDomain($article['link'] ?? ''));
        $host = $this->extractHost($article['link'] ?? '');
        $isTrustedDomain = $this->isTrustedDomain($host);

        if (empty($errors) && !$isTrustedDomain) {
            $passed = $this->openai->factCheck($title, $contentLower);
            if (!$passed) {
                $errors[] = 'Layer 5: OpenAI fact-check flagged article as suspicious.';
            }
        } elseif ($isTrustedDomain) {
            $warnings[] = 'Layer 5: skipped fact-check for trusted domain (' . $host . ')';
        }

        return [
            'passed' => empty($errors),
            'errors' => $errors,
            'warnings' => $warnings,
        ];
    }

    private function checkBlacklist(string $content): array
    {
        $errors = [];
        foreach ($this->blacklist['fake_entities'] ?? [] as $entity) {
            if ($entity && str_contains($content, mb_strtolower($entity))) {
                $errors[] = 'Layer 1: blacklist match – ' . $entity;
            }
        }
        return $errors;
    }

    private function checkPlaceholders(string $content): array
    {
        $errors = [];
        foreach ($this->blacklist['placeholder_patterns'] ?? [] as $pattern) {
            if (@preg_match('/' . $pattern . '/i', $content)) {
                if (preg_match('/' . $pattern . '/i', $content)) {
                    $errors[] = 'Layer 2: placeholder detected (' . $pattern . ')';
                }
            }
        }
        return $errors;
    }

    private function checkHallucinations(string $content): array
    {
        $warnings = [];
        foreach ($this->blacklist['ai_hallucination_patterns'] ?? [] as $pattern) {
            if (@preg_match('/' . $pattern . '/i', $content) && preg_match('/' . $pattern . '/i', $content)) {
                $warnings[] = 'Layer 3: hallucination pattern (' . $pattern . ')';
            }
        }
        return $warnings;
    }

    private function verifyDate(string $date): array
    {
        if (empty($date)) {
            return [];
        }
        $timestamp = strtotime($date);
        if (!$timestamp) {
            return [];
        }
        if ($timestamp - time() > 600) { // More than 10 minutes in future
            return ['Layer 4: publication date is in the future (' . $date . ')'];
        }
        return [];
    }

    private function checkSatireDomain(string $link): array
    {
        if (empty($link)) {
            return [];
        }
        $host = parse_url($link, PHP_URL_HOST);
        if (!$host) {
            return [];
        }
        $host = preg_replace('/^www\./', '', strtolower($host));
        foreach ($this->blacklist['satirical_domains'] ?? [] as $domain) {
            if (strtolower($domain) === $host) {
                return ['Layer 4: satirical domain detected (' . $domain . ')'];
            }
        }
        return [];
    }

    private function extractHost(string $url): ?string
    {
        if (empty($url)) {
            return null;
        }
        $host = parse_url($url, PHP_URL_HOST);
        if (!$host) {
            return null;
        }
        return preg_replace('/^www\./', '', strtolower($host));
    }

    private function isTrustedDomain(?string $host): bool
    {
        if (!$host) {
            return false;
        }
        return in_array($host, $this->trustedDomains, true);
    }
}
