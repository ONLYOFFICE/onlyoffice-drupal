<?php

namespace Drupal\onlyoffice;

/**
 * Copyright (c) Ascensio System SIA 2026.
 *
 * This program is free software; you can redistribute it and/or
 * modify it under the terms of the GNU General Public License
 * as published by the Free Software Foundation; either version 2
 * of the License, or (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program; if not, write to the Free Software
 * Foundation, Inc.,
 * 51 Franklin Street, Fifth Floor, Boston, MA  02110-1301, USA.
 */

use Drupal\Core\Entity\EntityStorageException;
use Drupal\Core\File\Exception\FileException;
use Drupal\file\FileInterface;
use Symfony\Component\HttpFoundation\JsonResponse;

/**
 * Handles the callback statuses shared by the ONLYOFFICE callback controllers.
 */
trait OnlyofficeCallbackTrait {

  /**
   * Logs users connecting to and disconnecting from co-editing.
   */
  protected function processEditing(object $body, array $context): JsonResponse {
    match ($body->actions[0]->type ?? NULL) {
      0 => $this->getLogger('onlyoffice')->notice('Disconnected from the media @type %label co-editing.', $context),
      1 => $this->getLogger('onlyoffice')->notice('Connected to the media @type %label co-editing.', $context),
      default => NULL,
    };

    return new JsonResponse(['error' => 0], 200);
  }

  /**
   * Downloads the file Docs gave in the callback.
   *
   * Uses the document service of the controller.
   *
   * @return string|\Symfony\Component\HttpFoundation\JsonResponse
   *   The file content, or the error response for Docs.
   */
  protected function downloadFromDocs(string $url, array $context): string|JsonResponse {
    try {
      ['path' => $path, 'query' => $query] = OnlyofficeUrlHelper::splitFileUrl($url);
    }
    catch (\UnexpectedValueException $e) {
      $this->getLogger('onlyoffice')->error('Invalid file URL @url when saving media @type %label.', $context + ['@url' => $url]);
      return new JsonResponse(['error' => 1, 'message' => 'Invalid file URL.'], 400);
    }

    try {
      $data = $this->documentService->getFile($path, $query);
    }
    catch (\RuntimeException $e) {
      $data = '';
    }

    if ($data === '') {
      $this->getLogger('onlyoffice')->error('Error download file from @url.', ['@url' => $url]);

      // Docs retries the callback only on 429 and 5xx, so a 4xx would lose
      // the changes on a transient failure.
      return new JsonResponse(['error' => 1, 'message' => 'Error download file from ' . $url], 502);
    }

    return $data;
  }

  /**
   * Writes the file Docs gave in the callback.
   *
   * Uses the file repository of the controller.
   *
   * @return \Drupal\file\FileInterface|\Symfony\Component\HttpFoundation\JsonResponse
   *   The new file, or the error response for Docs.
   */
  protected function writeFileOfSave(string $data, string $destination, array $context): FileInterface|JsonResponse {
    try {
      return $this->fileRepository->writeData($data, $destination);
    }
    catch (FileException | EntityStorageException $e) {
      $this->getLogger('onlyoffice')->error('Failed to write the file @uri of media @type %label: @message', $context + [
        '@uri' => $destination,
        '@message' => $e->getMessage(),
      ]);

      return new JsonResponse(['error' => 1, 'message' => 'Failed to write the file.'], 500);
    }
  }

  /**
   * Deletes the file written for a save that failed afterwards.
   */
  protected function deleteFileOfFailedSave(FileInterface $file): void {
    try {
      $file->delete();
    }
    catch (EntityStorageException $e) {
      $this->getLogger('onlyoffice')->error('Failed to delete the file @uri left by a failed save: @message', [
        '@uri' => $file->getFileUri(),
        '@message' => $e->getMessage(),
      ]);
    }
  }

}
