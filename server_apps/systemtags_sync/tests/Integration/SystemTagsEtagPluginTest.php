<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Personal tags contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\SystemTagsSync\Tests\Integration;

use OCA\DAV\Connector\Sabre\File as SabreFile;
use OCA\SystemTagsSync\Dav\SystemTagsEtagPlugin;
use OCP\Files\File;
use OCP\Files\Mount\IMountManager;
use OCP\IGroupManager;
use OCP\IUserSession;
use OCP\Server;
use PHPUnit\Framework\Attributes\Group;
use Sabre\DAV\PropFind;
use Sabre\DAV\Server as SabreServer;

#[Group('DB')]
class SystemTagsEtagPluginTest extends IntegrationTestCase {
	public function testAFileHasItsOwnValue(): void {
		$alice = $this->createUser('alice');
		$file = $this->userFolder($alice)->newFile('x.txt', 'x');
		$this->assertSame('', $this->plugin()->valueFor($file, false));

		$this->assign($file, $this->createTag('work'));

		$this->assertSame($this->values($file)['etag'], $this->plugin()->valueFor($file, false));
	}

	public function testATagChangeInAReceivedShareChangesTheRecipientsRoot(): void {
		$alice = $this->createUser('alice');
		$bob = $this->createUser('bob');
		$carol = $this->createUser('carol');
		$shared = $this->userFolder($alice)->newFolder('shared');
		$file = $shared->newFile('doc.txt', 'd');
		$this->shareFolder($shared, $alice, $bob);
		$this->userFolder($carol)->newFile('own.txt', 'o');

		$this->loginAsUser($bob);
		$bobRoot = $this->userFolder($bob);
		$this->loginAsUser($carol);
		$carolRoot = $this->userFolder($carol);
		$bobBefore = $this->plugin()->valueFor($bobRoot, false);
		$carolBefore = $this->plugin()->valueFor($carolRoot, false);

		$this->assign($file, $this->createTag('work'));

		$this->assertNotSame($bobBefore, $this->plugin()->valueFor($this->userFolder($bob), false));
		$this->assertSame($carolBefore, $this->plugin()->valueFor($this->userFolder($carol), false));
	}

	public function testTheValueIsStableWithoutChanges(): void {
		$alice = $this->createUser('alice');
		$bob = $this->createUser('bob');
		$this->shareFolder($this->userFolder($alice)->newFolder('shared'), $alice, $bob);
		$this->loginAsUser($bob);

		$this->assertSame(
			$this->plugin()->valueFor($this->userFolder($bob), false),
			$this->plugin()->valueFor($this->userFolder($bob), false),
		);
	}

	public function testTheHiddenEtagIsServedToAdminsOnly(): void {
		$alice = $this->createUser('alice');
		$file = $this->userFolder($alice)->newFile('x.txt', 'x');
		$this->assign($file, $this->createTag('work'));
		$this->assign($file, $this->createTag('retention', false));
		$values = $this->values($file);
		$this->assertNotSame('', $values['etag']);
		$this->assertNotSame('', $values['hidden']);

		$this->loginAsUser($alice);
		$asAlice = $this->propFind($file);
		$this->assertSame($values['etag'], $asAlice->get(SystemTagsEtagPlugin::ETAG_PROPERTY));
		$this->assertSame(404, $asAlice->getStatus(SystemTagsEtagPlugin::HIDDEN_ETAG_PROPERTY));

		$this->loginAsUser('admin');
		$asAdmin = $this->propFind($file);
		$this->assertSame($values['etag'], $asAdmin->get(SystemTagsEtagPlugin::ETAG_PROPERTY));
		$this->assertSame($values['hidden'], $asAdmin->get(SystemTagsEtagPlugin::HIDDEN_ETAG_PROPERTY));
	}

	/**
	 * Asks for both properties of the file through a WebDAV server, as the session user.
	 */
	private function propFind(File $file): PropFind {
		$node = $this->createMock(SabreFile::class);
		$node->method('getFileInfo')->willReturn($file);
		$server = new SabreServer();
		$this->plugin()->initialize($server);
		$propFind = new PropFind('files/' . $file->getName(), [
			SystemTagsEtagPlugin::ETAG_PROPERTY,
			SystemTagsEtagPlugin::HIDDEN_ETAG_PROPERTY,
		]);
		$server->emit('propFind', [$propFind, $node]);
		return $propFind;
	}

	private function plugin(): SystemTagsEtagPlugin {
		// A new plugin per request, as each request has its own.
		return new SystemTagsEtagPlugin(
			$this->store,
			Server::get(IMountManager::class),
			Server::get(IUserSession::class),
			Server::get(IGroupManager::class),
		);
	}
}
