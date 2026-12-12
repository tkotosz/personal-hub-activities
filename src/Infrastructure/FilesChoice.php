<?php

declare(strict_types=1);

namespace App\Infrastructure;

use App\Domain\FileReferences;
use League\Flysystem\Filesystem;
use League\Flysystem\FilesystemOperator;
use League\Flysystem\Local\LocalFilesystemAdapter;
use Psr\Log\LoggerInterface;
use SensitiveParameter;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Tkotosz\PersonalHubFlysystem\FilesServiceAdapter;

/**
 * Where the original files are kept, from the configuration: the hub's files service when
 * FILES_URL is set (through tkotosz/personal-hub-flysystem, with this service's SERVICE_TOKEN;
 * paths are whole files paths, `activities/…`), otherwise a local folder (FILES_LOCAL_DIR).
 */
final readonly class FilesChoice
{
    public function __construct(
        private HttpClientInterface $http,
        private LoggerInterface $logger,
        private string $filesUrl,
        #[SensitiveParameter] private string $serviceToken,
        private string $localDir,
    ) {
    }

    public function filesystem(): FilesystemOperator
    {
        return new Filesystem($this->filesUrl === ''
            ? new LocalFilesystemAdapter($this->localDir)
            : new FilesServiceAdapter($this->http, $this->filesUrl, $this->serviceToken, ''));
    }

    public function references(): FileReferences
    {
        return $this->filesUrl === ''
            ? new NoFileReferences()
            : new FilesServiceFileReferences($this->http, $this->logger, $this->filesUrl, $this->serviceToken);
    }
}
