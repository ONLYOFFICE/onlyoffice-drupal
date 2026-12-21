<?php

namespace Drupal\onlyoffice\Controller;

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

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Component\Uuid\Uuid;
use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Entity\EntityRepositoryInterface;
use Drupal\Core\Entity\EntityStorageException;
use Drupal\Core\File\Exception\FileException;
use Drupal\Core\File\FileSystemInterface;
use Drupal\file\FileRepositoryInterface;
use Drupal\media\Entity\Media;
use Drupal\onlyoffice\OnlyofficeAppConfig;
use Drupal\onlyoffice\OnlyofficeCallbackStatus;
use Drupal\onlyoffice\OnlyofficeCallbackTrait;
use Drupal\onlyoffice\OnlyofficeDocumentHelper;
use Drupal\onlyoffice\OnlyofficeDocumentService;
use Drupal\onlyoffice\OnlyofficeUrlHelper;
use Drupal\user\Entity\User;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;

/**
 * Returns responses for ONLYOFFICE Connector routes.
 */
class OnlyofficeCallbackController extends ControllerBase {

  use OnlyofficeCallbackTrait;

  /**
   * The entity repository.
   *
   * @var \Drupal\Core\Entity\EntityRepositoryInterface
   */
  protected $entityRepository;

  /**
   * The file system service.
   *
   * @var \Drupal\Core\File\FileSystemInterface
   */
  protected $fileSystem;

  /**
   * The time service.
   *
   * @var \Drupal\Component\Datetime\TimeInterface
   */
  protected $time;

  /**
   * The document service.
   *
   * @var \Drupal\onlyoffice\OnlyofficeDocumentService
   */
  protected $documentService;

  /**
   * The file repository.
   *
   * @var \Drupal\file\FileRepositoryInterface
   */
  protected $fileRepository;

  /**
   * Constructs a OnlyofficeCallbackController object.
   *
   * @param \Drupal\Core\Entity\EntityRepositoryInterface $entity_repository
   *   The entity repository.
   * @param \Drupal\Core\File\FileSystemInterface $file_system
   *   The file system service.
   * @param \Drupal\Component\Datetime\TimeInterface $time
   *   The time service.
   * @param \Drupal\onlyoffice\OnlyofficeDocumentService $document_service
   *   The document service.
   * @param \Drupal\file\FileRepositoryInterface $file_repository
   *   The file repository.
   */
  public function __construct(
    EntityRepositoryInterface $entity_repository,
    FileSystemInterface $file_system,
    TimeInterface $time,
    OnlyofficeDocumentService $document_service,
    FileRepositoryInterface $file_repository,
  ) {
    $this->entityRepository = $entity_repository;
    $this->fileSystem = $file_system;
    $this->time = $time;
    $this->documentService = $document_service;
    $this->fileRepository = $file_repository;
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container) {
    return new static(
          $container->get('entity.repository'),
          $container->get('file_system'),
          $container->get('datetime.time'),
          $container->get('onlyoffice.document_service'),
          $container->get('file.repository')
      );
  }

  /**
   * Method for processing callback.
   *
   * @param string $key
   *   The signed key.
   * @param \Symfony\Component\HttpFoundation\Request $request
   *   The request entity.
   *
   * @throws \Drupal\Core\Entity\EntityStorageException
   */
  public function callback(string $key, Request $request) {

    $body = json_decode($request->getContent());
    $this->getLogger('onlyoffice')->debug('Request from Document Editing Service: <br><pre><code>' . print_r($body, TRUE) . '</code></pre>');

    if (!is_object($body)) {
      $this->getLogger('onlyoffice')->error('The request body is missing.');
      return new JsonResponse(
        ['error' => 1, 'message' => 'The request body is missing.'],
        400
      );
    }

    if ($this->config('onlyoffice.settings')->get('doc_server_jwt')) {
      $token = $body->token ?? NULL;
      $inBody = TRUE;

      if (empty($token)) {
        $jwtHeader = OnlyofficeAppConfig::getJwtHeader();
        $header = $request->headers->get($jwtHeader);
        $token = $header !== NULL ? substr($header, strlen("Bearer ")) : $header;
        $inBody = FALSE;
      }

      if (empty($token)) {
        $this->getLogger('onlyoffice')->error('The request token is missing.');
        return new JsonResponse(
          ['error' => 1, 'message' => 'The request token is missing.'],
          401
        );
      }

      try {
        $bodyFromToken = JWT::decode($token, new Key($this->config('onlyoffice.settings')->get('doc_server_jwt'), 'HS256'));

        $body = $inBody ? $bodyFromToken : ($bodyFromToken->payload ?? NULL);

        if (!is_object($body)) {
          throw new \UnexpectedValueException('The token has no payload.');
        }
      }
      // A token that is not a string makes JWT::decode() throw a TypeError.
      catch (\Throwable $e) {
        $this->getLogger('onlyoffice')->error('Invalid request token.');
        return new JsonResponse(
          ['error' => 1, 'message' => 'Invalid request token.'],
          401
        );
      }
    }

    $linkParameters = OnlyofficeUrlHelper::decodeLinkToken('onlyoffice.callback', $key);

    if (!$linkParameters || count($linkParameters) !== 3) {
      $this->getLogger('onlyoffice')->error('Invalid link key: @key.', ['@key' => $key]);
      return new JsonResponse(
        ['error' => 1, 'message' => 'Invalid link key: ' . $key . '.'],
        400
      );
    }

    $uuid = $linkParameters[0];

    if (!$uuid || !Uuid::isValid($uuid)) {
      $this->getLogger('onlyoffice')->error('Invalid parameter UUID: @uuid.', ['@uuid' => $uuid]);
      return new JsonResponse(
        ['error' => 1, 'message' => 'Invalid parameter UUID: ' . $uuid . '.'],
        400
      );
    }

    $media = $this->entityRepository->loadEntityByUuid('media', $uuid);

    if (!$media) {
      $this->getLogger('onlyoffice')->error('The targeted media resource with UUID @uuid does not exist.', ['@uuid' => $uuid]);
      return new JsonResponse(
        [
          'error' => 1,
          'message' => 'The targeted media resource with UUID ' . $uuid . ' does not exist.',
        ],
        404
      );
    }

    $context = [
      '@type' => $media->bundle(),
      '%label' => $media->label(),
      'link' => OnlyofficeUrlHelper::getEditorLink($media)->toString(),
    ];

    $file = $media->get(OnlyofficeDocumentHelper::getSourceFieldName($media))->entity;

    if (!$file || $linkParameters[2] !== OnlyofficeDocumentHelper::getEditingKey($file)) {
      $this->getLogger('onlyoffice')->error('The link key of media @type %label is for another version of the document.', $context);
      return new JsonResponse(
        ['error' => 1, 'message' => 'The link key is for another version of the document.'],
        400
      );
    }

    // The user is taken from the link key, not from the body, which is not
    // signed without a secret. Docs calls back with the callback URL of the
    // user who changed the document last.
    $account = $this->entityTypeManager()->getStorage('user')->load($linkParameters[1]);

    if ($account) {
      $this->currentUser()->setAccount($account);
    }
    else {
      $this->currentUser()->setAccount(User::getAnonymousUser());
    }

    return match (OnlyofficeCallbackStatus::fromCallback($body->status ?? NULL)) {
      OnlyofficeCallbackStatus::Editing => $this->processEditing($body, $context),
      OnlyofficeCallbackStatus::MustSave,
      OnlyofficeCallbackStatus::Corrupted => $this->proccessSave($body, $media, $context),
      OnlyofficeCallbackStatus::Closed => $this->processClosed($context),
      default => new JsonResponse(['error' => 0], 200),
    };
  }

  /**
   * Logs that the editor was closed without changes.
   */
  private function processClosed(array $context): JsonResponse {
    $this->getLogger('onlyoffice')->notice('Media @type %label was closed with no changes.', $context);

    return new JsonResponse(['error' => 0], 200);
  }

  /**
   * Method for saving file.
   */
  private function proccessSave($body, Media $media, $context) {
    $edit_permission = $media->access("update", $this->currentUser()->getAccount());

    if (!$edit_permission) {
      $this->getLogger('onlyoffice')->error('Denied access to edit media @type %label.', $context);
      return new JsonResponse(
        [
          'error' => 1,
          'message' => 'User does not have edit access to this media.',
        ],
        403
      );
    }

    $download_url = $body->url ?? NULL;
    if ($download_url === NULL) {
      $this->getLogger('onlyoffice')->error('URL parameter not found when saving media @type %label.', $context);
      return new JsonResponse(
        ['error' => 1, 'message' => 'Url parameter not found'],
        400
      );
    }

    $new_data = $this->downloadFromDocs($download_url, $context);

    if ($new_data instanceof JsonResponse) {
      return $new_data;
    }

    $file = $media->get(OnlyofficeDocumentHelper::getSourceFieldName($media))->entity;

    $directory = $this->fileSystem->dirname($file->getFileUri());
    $separator = substr($directory, -1) == '/' ? '' : '/';
    $newDestination = $directory . $separator . $file->getFilename();

    try {
      $newFile = $this->fileRepository->writeData($new_data, $newDestination);
    }
    catch (FileException | EntityStorageException $e) {
      $this->getLogger('onlyoffice')->error('Failed to write the file of media @type %label: @message', $context + ['@message' => $e->getMessage()]);
      return new JsonResponse(['error' => 1, 'message' => 'Failed to save the document.'], 500);
    }

    $media->set(OnlyofficeDocumentHelper::getSourceFieldName($media), $newFile);
    $media->setNewRevision();
    $media->setRevisionUser($this->currentUser()->getAccount());
    $media->setRevisionCreationTime($this->time->getRequestTime());
    $media->setRevisionLogMessage('');

    try {
      $media->save();
    }
    catch (EntityStorageException $e) {
      $this->getLogger('onlyoffice')->error('Failed to save media @type %label: @message', $context + ['@message' => $e->getMessage()]);

      // Docs retries the callback, which writes the file again.
      try {
        $newFile->delete();
      }
      catch (EntityStorageException $e) {
        $this->getLogger('onlyoffice')->error('Failed to delete the file @uri left by the failed save: @message', [
          '@uri' => $newFile->getFileUri(),
          '@message' => $e->getMessage(),
        ]);
      }

      return new JsonResponse(['error' => 1, 'message' => 'Failed to save the document.'], 500);
    }

    $this->getLogger('onlyoffice')->notice('Media @type %label was successfully saved.', $context);
    return new JsonResponse(['error' => 0], 200);
  }

}
