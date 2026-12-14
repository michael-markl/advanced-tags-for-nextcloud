<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Personal tags contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\SystemTagsSync\Dav;

use OCA\DAV\Connector\Sabre\Directory;
use OCA\DAV\Connector\Sabre\Node;
use OCA\SystemTagsSync\Db\EtagStore;
use OCP\Files\FileInfo;
use OCP\Files\Mount\IMountManager;
use OCP\IGroupManager;
use OCP\IUserSession;
use Sabre\DAV\ICollection;
use Sabre\DAV\INode;
use Sabre\DAV\PropFind;
use Sabre\DAV\Server;
use Sabre\DAV\ServerPlugin;

/**
 * Adds the system tag ETags of files and folders.
 *
 * `st:systemtags-etag` changes when the visible system tags of the node or of anything below it
 * change, `st:hidden-systemtags-etag` the same for hidden tags, for admins only. A folder with
 * mounts below it combines its value with theirs, like core's normal ETag.
 */
class SystemTagsEtagPlugin extends ServerPlugin {
	public const NS = 'https://github.com/michael-markl/advanced-tags-for-nextcloud/ns/systemtags-sync';
	public const ETAG_PROPERTY = '{' . self::NS . '}systemtags-etag';
	public const HIDDEN_ETAG_PROPERTY = '{' . self::NS . '}hidden-systemtags-etag';

	/**
	 * Deprecated: the namespace from before the repository was renamed. Released Tagscloud clients
	 * still ask for it, so the same values are served under it until they use NS.
	 */
	public const LEGACY_NS = 'https://github.com/michael-markl/personal-tags-for-nextcloud/ns/systemtags-sync';
	public const LEGACY_ETAG_PROPERTY = '{' . self::LEGACY_NS . '}systemtags-etag';
	public const LEGACY_HIDDEN_ETAG_PROPERTY = '{' . self::LEGACY_NS . '}hidden-systemtags-etag';

	private const ETAG_PROPERTIES = [self::ETAG_PROPERTY, self::LEGACY_ETAG_PROPERTY];
	private const HIDDEN_ETAG_PROPERTIES = [self::HIDDEN_ETAG_PROPERTY, self::LEGACY_HIDDEN_ETAG_PROPERTY];

	/** @var array<int, array{etag: string, hidden: string}> */
	private array $cache = [];
	private ?bool $isAdmin = null;

	public function __construct(
		private EtagStore $store,
		private IMountManager $mountManager,
		private IUserSession $userSession,
		private IGroupManager $groupManager,
	) {
	}

	#[\Override]
	public function initialize(Server $server): void {
		$server->xml->namespaceMap[self::NS] = 'st';
		$server->xml->namespaceMap[self::LEGACY_NS] = 'stl';
		$server->on('preloadCollection', $this->preloadCollection(...));
		$server->on('propFind', $this->propFind(...));
	}

	private function preloadCollection(PropFind $propFind, ICollection $collection): void {
		if (!$collection instanceof Directory || !$this->isRequested($propFind)) {
			return;
		}
		$fileIds = [(int)$collection->getId()];
		foreach ($collection->getChildren() as $child) {
			if ($child instanceof Node) {
				$fileIds[] = (int)$child->getId();
			}
		}
		$this->load($fileIds);
	}

	private function propFind(PropFind $propFind, INode $node): void {
		if (!$node instanceof Node) {
			return;
		}
		foreach (self::ETAG_PROPERTIES as $property) {
			$propFind->handle($property, fn (): string => $this->valueFor($node->getFileInfo(), false));
		}
		foreach (self::HIDDEN_ETAG_PROPERTIES as $property) {
			$propFind->handle($property, fn (): ?string => $this->isAdmin() ? $this->valueFor($node->getFileInfo(), true) : null);
		}
	}

	private function isRequested(PropFind $propFind): bool {
		foreach ([...self::ETAG_PROPERTIES, ...self::HIDDEN_ETAG_PROPERTIES] as $property) {
			if ($propFind->getStatus($property) !== null) {
				return true;
			}
		}
		return false;
	}

	/**
	 * The value of a node in the current user's view, combined with the mounts below a folder.
	 */
	public function valueFor(FileInfo $info, bool $hidden): string {
		$fileId = (int)$info->getId();
		$own = $this->valuesOf([$fileId], $hidden)[$fileId];
		if ($info->getType() !== FileInfo::TYPE_FOLDER) {
			return $own;
		}

		$path = rtrim($info->getPath(), '/');
		$mountRoots = [];
		foreach ($this->mountManager->findIn($path) as $mount) {
			$rootId = $mount->getStorageRootId();
			if ($rootId > 0) {
				$mountRoots[substr(rtrim($mount->getMountPoint(), '/'), strlen($path))] = $rootId;
			}
		}
		if ($mountRoots === []) {
			return $own;
		}

		ksort($mountRoots, SORT_STRING);
		$values = $this->valuesOf(array_values($mountRoots), $hidden);
		$parts = [$own];
		foreach ($mountRoots as $relativePath => $rootId) {
			$parts[] = $relativePath . '/' . $values[$rootId];
		}
		return md5(implode('::', $parts));
	}

	/**
	 * @param list<int> $fileIds
	 * @return array<int, string>
	 */
	private function valuesOf(array $fileIds, bool $hidden): array {
		$this->load(array_values(array_filter($fileIds, fn (int $fileId): bool => !isset($this->cache[$fileId]))));
		$values = [];
		foreach ($fileIds as $fileId) {
			$values[$fileId] = $this->cache[$fileId][$hidden ? 'hidden' : 'etag'];
		}
		return $values;
	}

	/** @param list<int> $fileIds */
	private function load(array $fileIds): void {
		if ($fileIds === []) {
			return;
		}
		$found = $this->store->get($fileIds);
		foreach ($fileIds as $fileId) {
			$this->cache[$fileId] = $found[$fileId] ?? ['etag' => '', 'hidden' => ''];
		}
	}

	private function isAdmin(): bool {
		if ($this->isAdmin === null) {
			$userId = $this->userSession->getUser()?->getUID();
			$this->isAdmin = $userId !== null && $this->groupManager->isAdmin($userId);
		}
		return $this->isAdmin;
	}
}
