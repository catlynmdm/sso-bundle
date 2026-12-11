<?php

declare(strict_types=1);

namespace Catlyn\SsoBundle\Provisioning;

use Psr\Log\LoggerInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Entra drops the groups claim when a user is in too many groups ("overage").
 * This reads them from Microsoft Graph instead; needs the GroupMember.Read.All scope.
 */
final class GraphGroups
{
    private const URL = 'https://graph.microsoft.com/v1.0/me/transitiveMemberOf/microsoft.graph.group?$select=id,displayName&$top=999';

    public function __construct(
        private readonly HttpClientInterface $httpClient,
        private readonly LoggerInterface $logger,
        private readonly int $timeout = 10,
    ) {
    }

    /** @return string[] group ids and display names */
    public function fetch(string $accessToken): array
    {
        $values = [];
        $url = self::URL;
        $pages = 0;
        try {
            while ($url && $pages++ < 10) {
                $data = $this->httpClient->request('GET', $url, [
                    'auth_bearer' => $accessToken,
                    'timeout' => $this->timeout,
                ])->toArray();
                foreach ($data['value'] ?? [] as $group) {
                    foreach (['id', 'displayName'] as $field) {
                        if (!empty($group[$field])) {
                            $values[] = (string) $group[$field];
                        }
                    }
                }
                $url = $data['@odata.nextLink'] ?? null;
                if ($url && !str_starts_with($url, 'https://graph.microsoft.com/')) {
                    break;
                }
            }
        } catch (\Throwable $e) {
            $this->logger->warning('Catlyn SSO: could not read groups from Microsoft Graph: ' . $e->getMessage());
        }

        return array_values(array_unique($values));
    }
}
