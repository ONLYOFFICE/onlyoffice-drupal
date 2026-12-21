<?php

namespace Drupal\onlyoffice_form\Controller;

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
use Drupal\Core\StreamWrapper\StreamWrapperManager;
use Drupal\Core\TempStore\SharedTempStoreFactory;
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
class OnlyofficeFormCallbackController extends ControllerBase {

  use OnlyofficeCallbackTrait;

  /**
   * The user account for the current operation.
   *
   * @var \Drupal\user\UserInterface
   */
  protected $account;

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
   * The tempstore factory.
   *
   * @var \Drupal\Core\TempStore\SharedTempStoreFactory
   */
  protected $tempstoreFactory;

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
   * @param \Drupal\Core\TempStore\SharedTempStoreFactory $tempstore_factory
   *   The tempstore factory.
   * @param \Drupal\onlyoffice\OnlyofficeDocumentService $document_service
   *   The document service.
   * @param \Drupal\file\FileRepositoryInterface $file_repository
   *   The file repository.
   */
  public function __construct(
    EntityRepositoryInterface $entity_repository,
    FileSystemInterface $file_system,
    TimeInterface $time,
    SharedTempStoreFactory $tempstore_factory,
    OnlyofficeDocumentService $document_service,
    FileRepositoryInterface $file_repository,
  ) {
    $this->entityRepository = $entity_repository;
    $this->fileSystem = $file_system;
    $this->time = $time;
    $this->tempstoreFactory = $tempstore_factory;
    $this->documentService = $document_service;
    $this->fileRepository = $file_repository;
    $this->account = $this->currentUser();
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container) {
    return new static(
          $container->get('entity.repository'),
          $container->get('file_system'),
          $container->get('datetime.time'),
          $container->get('tempstore.shared'),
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

    $linkParameters = OnlyofficeUrlHelper::decodeLinkToken('onlyoffice_form.callback', $key);

    if (!$linkParameters || count($linkParameters) !== 2) {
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

    // The user is taken from the link key, not from the body, which is not
    // signed without a secret. Docs calls back with the callback URL of the
    // user who submitted the form.
    $account = $this->entityTypeManager()->getStorage('user')->load($linkParameters[1]);

    // We can't directly set the account on the current user service
    // Instead, we'll use the account for operations but keep track of it.
    if (!$account) {
      $account = User::getAnonymousUser();
    }

    // Store the account for later use.
    $this->account = $account;

    return match (OnlyofficeCallbackStatus::fromCallback($body->status ?? NULL)) {
      OnlyofficeCallbackStatus::Editing => $this->processEditing($body, $context),
      OnlyofficeCallbackStatus::NotFound,
      OnlyofficeCallbackStatus::MustSave,
      OnlyofficeCallbackStatus::Corrupted,
      OnlyofficeCallbackStatus::Closed => new JsonResponse(['error' => 0], 200),
      OnlyofficeCallbackStatus::MustForceSave,
      OnlyofficeCallbackStatus::CorruptedForceSave => $this->proccessForceSave($body, $media, $context),
      default => new JsonResponse(['error' => 1, 'message' => 'Unknown status: ' . json_encode($body->status ?? NULL)], 400),
    };
  }

  /**
   * Method for force saving file.
   */
  private function proccessForceSave($body, Media $media, $context) {
    // Docs also force saves the form being filled in, for example on a timer;
    // only the submitted form is kept.
    if (($body->forcesavetype ?? NULL) !== 3) {
      return new JsonResponse(['error' => 0], 200);
    }

    $download_url = $body->url ?? NULL;
    if ($download_url === NULL) {
      $this->getLogger('onlyoffice')->error('URL parameter not found when saving media @type %label.', $context);
      return new JsonResponse(
        ['error' => 1, 'message' => 'Url parameter not found'],
        400
      );
    }

    // Get the original file from the media entity.
    $file = $media->get(OnlyofficeDocumentHelper::getSourceFieldName($media))->entity;
    $file_extension = pathinfo($file->getFilename(), PATHINFO_EXTENSION);
    $media_name = $media->label();

    $new_data = $this->downloadFromDocs($download_url, $context);

    if ($new_data instanceof JsonResponse) {
      return $new_data;
    }

    // Create a dedicated directory for this media's submissions.
    $media_uuid = $media->uuid();
    // Submissions are stored in the same file system as the form.
    $submission_directory = StreamWrapperManager::getScheme($file->getFileUri()) . '://onlyoffice_forms/submissions/' . $media_uuid;
    $this->fileSystem->prepareDirectory($submission_directory, FileSystemInterface::CREATE_DIRECTORY);

    // Generate a unique filename that includes the form name.
    $timestamp = $this->time->getRequestTime();
    $unique_id = substr(hash('sha256', $timestamp . rand()), 0, 8);
    $sanitized_name = preg_replace('/[^a-zA-Z0-9_-]/', '_', $media_name);
    $new_filename = $sanitized_name . '_submission_' . $unique_id . '.' . $file_extension;

    // Set the destination for the new file.
    $newDestination = $submission_directory . '/' . $new_filename;

    try {
      $newFile = $this->fileRepository->writeData($new_data, $newDestination);
    }
    catch (FileException | EntityStorageException $e) {
      $this->getLogger('onlyoffice_form')->error('Failed to write the form submission for media @type %label: @message', $context + ['@message' => $e->getMessage()]);
      return new JsonResponse(['error' => 1, 'message' => 'Failed to save the form submission.'], 500);
    }

    // Create a form submission entity.
    $submission = $this->entityTypeManager()->getStorage('onlyoffice_form_submission')->create([
      'media_id' => $media->id(),
      'file_id' => $newFile->id(),
    // This will be 0 for anonymous users, which is correct.
      'uid' => $this->account->id(),
    ]);

    try {
      $submission->save();
    }
    catch (EntityStorageException $e) {
      $this->getLogger('onlyoffice_form')->error('Failed to save the form submission for media @type %label: @message', $context + ['@message' => $e->getMessage()]);

      try {
        $newFile->delete();
      }
      catch (EntityStorageException $e) {
        $this->getLogger('onlyoffice_form')->error('Failed to delete the file @uri left by the failed submission: @message', [
          '@uri' => $newFile->getFileUri(),
          '@message' => $e->getMessage(),
        ]);
      }

      return new JsonResponse(['error' => 1, 'message' => 'Failed to save the form submission.'], 500);
    }

    // For anonymous users, also store the submission in the session.
    if ($this->account->isAnonymous()) {
      // Use Drupal's shared tempstore for cross-session persistence.
      $tempstore = $this->tempstoreFactory->get('onlyoffice_form');

      // Store with a unique key that includes the media ID.
      $key = 'submission_' . $media->id() . '_' . ($body->key ?? '');

      // Set with a longer expiration (default is 1 week)
      $tempstore->set($key, TRUE);

      $this->getLogger('onlyoffice_form')->debug('Stored submission in shared tempstore with key: @key', ['@key' => $key]);
    }

    $this->getLogger('onlyoffice_form')->notice('Form submission for media @type %label was successfully saved.', $context);
    return new JsonResponse(['error' => 0], 200);
  }

}
