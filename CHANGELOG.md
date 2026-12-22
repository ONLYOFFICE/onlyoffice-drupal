# Change Log

## [Unreleased]
## Changed
- minimum supported drupal version is 10.3
- minimum supported ONLYOFFICE Docs version is 8.3
- ONLYOFFICE Docs secret key must be at least 32 characters long
- ONLYOFFICE Docs address and secret key settings renamed and given descriptions
- fixed opening media in the editor without access to view it
- PDF forms are stored in the file system and directory of the file field of the ONLYOFFICE PDF form media type, and submitted forms in the file system of their form
- fixed the files of deleted form submissions left in the file system
- fixed the author of the revision saved after co-editing: it is the user who changed the document last, not the one who closed it last
- fixed PHP warnings and errors on callbacks from ONLYOFFICE Docs with the token only in the header or with missing or malformed fields
- fixed the missing configuration schema of the preview formatter, the ONLYOFFICE PDF form media source and the ONLYOFFICE form field
- fixed the blank editor page for an unsupported file format: it shows the error message instead
- fixed the untranslated and mistranslated strings, and the description of the ONLYOFFICE Connector permission
- fixed forged callbacks when the ONLYOFFICE Docs secret key is not set: a link key is accepted only by its own link, the callback acts as the user who opened the editor, and files are downloaded only from the ONLYOFFICE Docs address in the settings
- fixed the document downloaded by ONLYOFFICE Docs allowed in shared caches: it is served with the access of the user who opened the editor
- fixed joining the editing session of a document when the ONLYOFFICE Docs secret key is not set: the document key was built from the file and its change time, and the preview on public pages revealed the key of the editor; the key is now signed with the site secret
- fixed the callback answering 400 when Drupal failed to download the saved document from ONLYOFFICE Docs, which ONLYOFFICE Docs does not retry: the changes waited in ONLYOFFICE Docs until the document was opened again; it now answers 5xx, so ONLYOFFICE Docs retries the save
- fixed the editor page answering 500 for media without a file and 200 for an unsupported file format: it answers 404 and 415
- the callback answers 409 rather than 400 when the editor was opened for another version of the file, for example when the file of the media was replaced while the document was being edited
- fixed editing media under content moderation: the editor opened the published revision, and saving it left a newer draft behind; a user who can view and edit the draft now edits it, and saving keeps it a draft; other users get the published revision for viewing only
- fixed the editor config on the editor page and the form submission page not escaped for HTML: a file name with `<!--<script` broke the page script
- fixed the download for ONLYOFFICE Docs answering 500 when the user who opened the editor has been deleted: the file is downloaded with the access of an anonymous user
- the callback and the download for ONLYOFFICE Docs refuse a token that ONLYOFFICE Docs issued for another request, and the requests to ONLYOFFICE Docs name the request in their token, as ONLYOFFICE Docs 10.0 requires when its token purpose check is strict
- fixed the file left in the file system, and the error page returned to ONLYOFFICE Docs, when saving the media or the form submission fails
- the "View in ONLYOFFICE" and "Edit in ONLYOFFICE" operations pass their cacheability to Drupal 11.3 and later, so cached operation links follow the user's access to the media

## Added
- addresses for internal requests between Drupal and ONLYOFFICE Docs in the advanced server settings
- authorization header setting
- connection check to ONLYOFFICE Docs when saving the settings
- welcome description with useful links on the settings page
- ONLYOFFICE Docs Connect banner on the settings page
- expiration time for the download links
- saving a copy of the document from the editor
- plugins, macros and document protection settings
- editor customization settings: chat, compact header, feedback, help and theme
- setting to disable certificate verification of ONLYOFFICE Docs
- templates of new documents in more languages, and separate templates for Norwegian Bokmål and Nynorsk
- support for firebase/php-jwt 7
- status report warning about a short ONLYOFFICE Docs secret key
- status report warning when submitted forms are stored in the public file system
- support for drupal 12

## 3.0.0
## Added
- support for drupal 11

## 2.0.0
## Added
- new ONLYOFFICE Form submodule
- new ONLYOFFICE Form media type
- new ONLYOFFICE Form field type, widget and formatter
- creating and managing ONLYOFFICE forms and submissions
- editing pdf forms

## Changed
- fixed the problem when the file was saved empty if there was an error getting the file from the document server (https://www.drupal.org/project/onlyoffice/issues/3362004)
- remove support for drupal 9

## 1.0.5
## Changed
- code refactoring after Drupal review

## 1.0.4
## Changed
- code refactoring after Drupal review

## 1.0.3
## Changed
- update composer file

## 1.0.2
## Changed
- update dependency

## 1.0.1
## Changed
- refactoring code according to Drupal practice

## 1.0.0
## Added
- configuration page of plugin
- coediting docx, xlsx, pptx by authors
- embedded view djvu, doc, docm, dot, dotm, dotx, epub, fb2, fodt, html, mht,
  odt, ott, oxps, pdf, rtf, txt, xps, xml, csv, fods, ods, ots, xls, xlsm, xlt,
  xltm, xltx, fodp, odp, otp, pot, potm, potx, pps, ppsm, ppsx, ppt,
  pptm on public page
- JWT support
- detecting mobile browser
- set favicon on editor page
- add goBack url for document editor
