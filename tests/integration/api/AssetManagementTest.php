<?php

/*
 * This file is part of huseyinfiliz/rewind.
 *
 * Copyright (c) 2026 Hüseyin Filiz.
 *
 * For the full copyright and license information, please view the LICENSE.md
 * file that was distributed with this source code.
 */

namespace HuseyinFiliz\Rewind\Tests\integration\api;

use Flarum\Testing\integration\RetrievesAuthorizedUsers;
use Flarum\Testing\integration\TestCase;
use Illuminate\Contracts\Filesystem\Factory as FilesystemFactory;
use Laminas\Diactoros\UploadedFile;

class AssetManagementTest extends TestCase
{
    use RetrievesAuthorizedUsers;

    /** @var list<string> */
    protected array $createdDiskPaths = [];

    /** @var list<string> */
    protected array $tempFiles = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->extension('huseyinfiliz-rewind');

        $this->prepareDatabase([
            'users' => [
                $this->normalUser(),
                ['id' => 3, 'username' => 'mod', 'email' => 'mod@machine.local', 'password' => 'test-password', 'is_email_confirmed' => 1],
            ],
            'group_user' => [
                ['user_id' => 3, 'group_id' => 4],
            ],
            'group_permission' => [
                ['group_id' => 3, 'permission' => 'huseyinfiliz-rewind.viewForum'],
                ['group_id' => 4, 'permission' => 'huseyinfiliz-rewind.moderate'],
            ],
        ]);
    }

    protected function tearDown(): void
    {
        if (! empty($this->createdDiskPaths)) {
            $disk = $this->app()->getContainer()->make(FilesystemFactory::class)->disk('flarum-assets');
            foreach ($this->createdDiskPaths as $path) {
                if ($disk->exists($path)) {
                    $disk->delete($path);
                }
            }
        }

        foreach ($this->tempFiles as $tmp) {
            if (is_file($tmp)) {
                @unlink($tmp);
            }
        }

        parent::tearDown();
    }

    protected function makeUploadedFile(string $contents, string $clientFilename, string $mimeType = 'image/png'): UploadedFile
    {
        $tmp = tempnam(sys_get_temp_dir(), 'rw_asset_');
        file_put_contents($tmp, $contents);
        $this->tempFiles[] = $tmp;

        return new UploadedFile($tmp, strlen($contents), UPLOAD_ERR_OK, $clientFilename, $mimeType);
    }

    protected function tinyPngBytes(): string
    {
        return (string) base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
    }

    /** @test */
    public function non_admin_users_cannot_access_asset_endpoints()
    {
        $guestList = $this->send($this->request('GET', '/api/rewind-assets'));
        $this->assertEquals(403, $guestList->getStatusCode());

        $userList = $this->send($this->request('GET', '/api/rewind-assets', ['authenticatedAs' => 2]));
        $this->assertEquals(403, $userList->getStatusCode());

        $modList = $this->send($this->request('GET', '/api/rewind-assets', ['authenticatedAs' => 3]));
        $this->assertEquals(403, $modList->getStatusCode());

        $modUpload = $this->send(
            $this->request('POST', '/api/rewind-assets', ['authenticatedAs' => 3])
                ->withUploadedFiles(['file' => $this->makeUploadedFile($this->tinyPngBytes(), 'banner.png')])
        );
        $this->assertEquals(403, $modUpload->getStatusCode());

        $modDelete = $this->send($this->request('DELETE', '/api/rewind-assets/banner.png', ['authenticatedAs' => 3]));
        $this->assertEquals(403, $modDelete->getStatusCode());
    }

    /** @test */
    public function admin_can_upload_list_and_delete_assets()
    {
        $uploadResponse = $this->send(
            $this->request('POST', '/api/rewind-assets', ['authenticatedAs' => 1])
                ->withUploadedFiles(['file' => $this->makeUploadedFile($this->tinyPngBytes(), 'Hero Banner.PNG')])
        );

        $this->assertEquals(201, $uploadResponse->getStatusCode());
        $uploadBody = json_decode((string) $uploadResponse->getBody(), true);
        $asset = $uploadBody['asset'];
        $this->assertSame('hero-banner.png', $asset['filename']);
        $this->assertStringContainsString('/assets/rewind/hero-banner.png', $asset['url']);
        $this->createdDiskPaths[] = 'rewind/'.$asset['filename'];

        // Duplicate filename should not overwrite existing file
        $dupResponse = $this->send(
            $this->request('POST', '/api/rewind-assets', ['authenticatedAs' => 1])
                ->withUploadedFiles(['file' => $this->makeUploadedFile($this->tinyPngBytes(), 'Hero Banner.PNG')])
        );
        $this->assertEquals(201, $dupResponse->getStatusCode());
        $dupBody = json_decode((string) $dupResponse->getBody(), true);
        $this->assertNotSame('hero-banner.png', $dupBody['asset']['filename']);
        $this->assertStringStartsWith('hero-banner-', $dupBody['asset']['filename']);
        $this->createdDiskPaths[] = 'rewind/'.$dupBody['asset']['filename'];

        $listResponse = $this->send($this->request('GET', '/api/rewind-assets', ['authenticatedAs' => 1]));
        $this->assertEquals(200, $listResponse->getStatusCode());
        $listBody = json_decode((string) $listResponse->getBody(), true);
        $filenames = array_column($listBody['assets'], 'filename');
        $this->assertContains('hero-banner.png', $filenames);
        $this->assertContains($dupBody['asset']['filename'], $filenames);

        $deleteResponse = $this->send($this->request('DELETE', '/api/rewind-assets/hero-banner.png', ['authenticatedAs' => 1]));
        $this->assertEquals(200, $deleteResponse->getStatusCode());

        $missingDelete = $this->send($this->request('DELETE', '/api/rewind-assets/hero-banner.png', ['authenticatedAs' => 1]));
        $this->assertEquals(404, $missingDelete->getStatusCode());
    }

    /** @test */
    public function upload_rejects_disallowed_extensions_and_invalid_contents()
    {
        $svgResponse = $this->send(
            $this->request('POST', '/api/rewind-assets', ['authenticatedAs' => 1])
                ->withUploadedFiles(['file' => $this->makeUploadedFile('<svg><script>alert(1)</script></svg>', 'evil.svg', 'image/svg+xml')])
        );
        $this->assertEquals(400, $svgResponse->getStatusCode());

        $fakePngResponse = $this->send(
            $this->request('POST', '/api/rewind-assets', ['authenticatedAs' => 1])
                ->withUploadedFiles(['file' => $this->makeUploadedFile('<?php echo 1;', 'shell.png', 'image/png')])
        );
        $this->assertEquals(400, $fakePngResponse->getStatusCode());

        $mismatchedExtResponse = $this->send(
            $this->request('POST', '/api/rewind-assets', ['authenticatedAs' => 1])
                ->withUploadedFiles(['file' => $this->makeUploadedFile($this->tinyPngBytes(), 'actually-png.jpg', 'image/jpeg')])
        );
        $this->assertEquals(400, $mismatchedExtResponse->getStatusCode());
    }
}
