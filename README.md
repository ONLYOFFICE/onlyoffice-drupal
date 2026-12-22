# ONLYOFFICE module for Drupal

Contents of this file
---------------------

 * Introduction
 * Requirements
 * Compatibility
 * Installation
 * Configuration
 * Usage
 * Installing ONLYOFFICE Docs
 * Known issues

## Introduction

The ONLYOFFICE module allows users to view and edit files stored in the [Drupal](https://www.drupal.org) Media module using [ONLYOFFICE Docs](https://www.onlyoffice.com/docs).

The module allows to:

* Edit text documents, spreadsheets, and presentations.
* Preview files on public pages.
* Collaborate on documents using two co-editing modes (real-time and
paragraph-locking).
* Create and fill out PDF forms.

**Supported formats:**

* **For editing:** DOCX, XLSX, PPTX, PDF forms.
* **For viewing only:** DJVU, DOC, DOCM, DOT, DOTM, DOTX, EPUB, FB2, FODT, HTML,
MHT, ODT, OTT, OXPS, PDF, RTF, TXT, XPS, XML, CSV, FODS, ODS, OTS, XLS,
XLSM, XLT, XLTM, XLTX, FODP, ODP, OTP, POT, POTM, POTX, PPS, PPSM, PPSX,
PPT, PPTM.

For a full description of the module, visit the project page: [drupal.org/project/onlyoffice](https://www.drupal.org/project/onlyoffice).

To submit bug reports and feature suggestions, or track changes: [drupal.org/project/issues/onlyoffice](https://www.drupal.org/project/issues/onlyoffice).

## Requirements

- **firebase/php-jwt**: 6.x or 7.x

Make sure to run:

```bash
composer require "firebase/php-jwt:^6.0 || ^7.0"
```

Recent Composer versions refuse to install firebase/php-jwt 6.x because of a
security advisory and install 7.x. Version 7.x requires the ONLYOFFICE Docs
secret key to be at least 32 characters long.

## Compatibility

| Module version | Drupal       | ONLYOFFICE Docs |
|----------------|--------------|-----------------|
| 4.0.0          | 10.3, 11, 12 | 8.3 and later   |

## Installation

**Step 1: Add the module**

First way: Add a module using [Drupal's User Interface (easy)](https://www.drupal.org/docs/extending-drupal/installing-modules#s-add-a-module-using-drupals-user-interface-easy).

1. On the Admin toolbar project page on drupal.org
(https://www.drupal.org/project), scroll to the Downloads section
at the bottom of the page.
2. Copy the address of the tar.gz link. Depending on your device and
browser, you might do this by right clicking and selecting Copy link address.
3. In the Manage administrative menu, navigate to Extend (admin/modules).
The Extend page appears.
4. Click Install new module. The Install new module page appears.
5. In the field Install from a URL, paste the copied download link.
6. Click Install to upload and unpack the new module on the server.
The files are being downloaded to the modules directory.

Second way: Add a module with [Composer](https://www.drupal.org/docs/extending-drupal/installing-modules#s-add-a-module-with-composer).

Enter the following command at the root of your site:

```
composer require onlyoffice/onlyoffice-drupal
```

**Step 2: Enable the module**

First way: Using the Drupal User Interface (easy).
1. Navigate to the Extend page (admin/modules) via the Manage
administrative menu.
2. Locate the ONLYOFFICE Connector module and check the box.
3. Click Install to enable.

Second way: Using the command line (advanced, but very efficient).
1. Run the following Drush command, giving the project name as a parameter:

```
drush pm:enable onlyoffice
```
2. Follow the instructions on the screen.

## Configuration

In Drupal, open the `~/config/system/onlyoffice-settings` page with administrative settings for **ONLYOFFICE** section. Or follow *Configuration –> MEDIA –> ONLYOFFICE Connector settings*.

Enter the address to connect ONLYOFFICE Document Server:

```
https://<documentserver>/
```

Where **documentserver** is the name of the server with the ONLYOFFICE
Document Server installed.
The address must be accessible for the user browser and from the Drupal server.
The Drupal server address must also be accessible from ONLYOFFICE
Document Server for correct work.

If ONLYOFFICE Docs uses a self-signed certificate, select
**Disable certificate verification (insecure)** so that Drupal accepts it in
the requests to ONLYOFFICE Docs. Use it only for testing.

Sometimes your network configuration might not allow the requests between
Drupal and ONLYOFFICE Document Server using the public addresses.
The *Advanced server settings* allow you to set the ONLYOFFICE Document Server
address for internal requests from the Drupal server and the returning Drupal
address for internal requests from ONLYOFFICE Document Server.
Enter them in the **ONLYOFFICE Docs address for internal requests from the server**
and **Server address for internal requests from ONLYOFFICE Docs** fields.

Configuration settings include JWT, enabled by default to protect the editors from unauthorized access. If setting a custom **ONLYOFFICE Docs secret key**, ensure it matches the one in the ONLYOFFICE Docs [config file](https://api.onlyoffice.com/docs/docs-api/additional-api/signature/) for proper validation. The key must be at least 32 characters long. If a shorter key is set, for example in `settings.php`, the status report shows a warning, or an error when the installed firebase/php-jwt version rejects the key and the editors stop working.

The **Authorization header** in the *Advanced server settings* sets the header
used to pass the token between Drupal and ONLYOFFICE Docs. Leave it blank to use
the default `Authorization` header. If you change it, set the same header in
the ONLYOFFICE Docs config file.

The *Editor customization settings* change the editor interface: show or hide
the **Chat**, **Feedback & Support** and **Help** buttons, make the header more
compact and choose the default editor theme. **Same as system** follows the
light or dark mode of the user's system.

The *Security* settings control what the editor allows:

* **Enable plugins** shows the plugins in the editor.
* **Run document macros** runs the macros saved in documents.
* **Enable document protection for** sets who can protect documents in the
  editor: all users who can edit the document or only its owner.

### settings.php

The settings can also be defined in the `settings.php` file of the site:

```php
$config['onlyoffice.settings']['{setting_key}'] = '{setting_value}';
```

Set the on/off settings to `TRUE` or `FALSE` without quotes.

The values defined there take precedence over the values saved on the settings
page and are not stored in the database, which is useful for the secret key.
The settings page keeps showing the saved values.

| Setting key               | Setting                                                       | Values                                          |
|---------------------------|---------------------------------------------------------------|-------------------------------------------------|
| `doc_server_url`          | ONLYOFFICE Docs address                                       | address                                         |
| `verify_peer_off`         | Disable certificate verification (insecure)                   | `TRUE`, `FALSE`                                 |
| `doc_server_jwt`          | ONLYOFFICE Docs secret key                                    | text                                            |
| `doc_server_jwt_header`   | Authorization header                                          | header name                                     |
| `doc_server_internal_url` | ONLYOFFICE Docs address for internal requests from the server | address                                         |
| `storage_url`             | Server address for internal requests from ONLYOFFICE Docs     | address                                         |
| `chat`                    | Display Chat menu button                                      | `TRUE`, `FALSE`                                 |
| `compact_header`          | Display the header more compact                               | `TRUE`, `FALSE`                                 |
| `feedback`                | Display Feedback & Support menu button                        | `TRUE`, `FALSE`                                 |
| `help`                    | Display Help menu button                                      | `TRUE`, `FALSE`                                 |
| `theme`                   | Default editor theme                                          | `theme-system`, `default-light`, `default-dark` |
| `plugins`                 | Enable plugins                                                | `TRUE`, `FALSE`                                 |
| `macros`                  | Run document macros                                           | `TRUE`, `FALSE`                                 |
| `protection`              | Enable document protection for                                | `all`, `owner`                                  |

## Checking the connection

When the settings are saved, the module checks the connection to ONLYOFFICE Docs:
it requests the health status and the version of ONLYOFFICE Docs and converts a test
document, which checks the addresses in both directions and the secret key.

You will see a message either with the ONLYOFFICE Docs version or with the cause
of the error. The settings are saved even if the check fails.

## Usage

### Edit files already uploaded to Drupal

All office files added to Media can be opened for editing. In the last
table column, call the drop-down list and select the Edit in ONLYOFFICE action.
The editor opens in the same tab. Users with Administrator rights are able
to co-edit files using ONLYOFFICE Docs. All changes are saved in the same file.

### Create new posts

When creating a post, you can add the new ONLYOFFICE element.

1. Go to Structure -> Content types -> Manage fields. On the opened page, click
*Add field*. Add a new field: File or Media. Set the label and save.

2. For the added File field, specify the file extensions. Go to Structure ->
Content types -> Manage fields. In the *Allowed file extensions* field, specify
the file formats that will be shown in the editors (docx,xlsx,pptx).

   For the added Media field, click the Document checkbox.

3. Go to Structure -> Media types -> Document -> Manage display.

   For the Document field, specify the *ONLYOFFICE Preview* format. By clicking on the gear symbol, you can specify the dimensions of the embedded editor window.

When you are done with the pre-settings, you can create posts on the Content
tab. Click on the *Add Content* button and select the created content.

Specify title and select a file (if the content contains File fields).

For Media section, specify the name of the previously uploaded file.

Your site visitors will also be able to view the created page
(People -> Permissions -> View published content).

<p align="center">
  <a href="https://www.onlyoffice.com/office-for-drupal">
    <img width="800" src="https://static-site.onlyoffice.com/public/images/templates/office-for-drupal/docs-app/screen1@2x.png" alt="ONLYOFFICE for Drupal">
  </a>
</p>

### Work with forms

The ONLYOFFICE form section allows Drupal users to create new PDF forms: *Manage-> Content -> ONLYOFFICE form*.

**Creating, uploading, editing PDF forms**

To create a new PDF form, click the *Create&Upload* button. Select the *Blank* option and fill in the name for the new file.

To upload, select the *Upload* option and upload a PDF form from your device.

The created/uploaded file will appear in the list on the Forms page and open in editing mode in the ONLYOFFICE editor in a new tab.

**Publishing PDF forms on a Drupal page**

To add a PDF form to a Drupal page, some initial setup is required. Navigate to *Manage –> Structure –> Content types*. For the desired content type, select *Manage fields*. On the next page, click *Create a new field*, choose *ONLYOFFICE form*, and set a field name. This will add a field of the ONLYOFFICE form type to the selected content type.

To add a PDF form to a site page, navigate to *Manage –> Content*. Click the *Add content* button and select the content type that includes the previously added ONLYOFFICE form field. In the form field, enter the name of the existing form. If the form hasn’t been created yet, click *Create new ONLYOFFICE form* to open the PDF Forms section, where you can upload or create a new PDF form. Finally, click the Save button to complete the page creation in Drupal.

**Filling out PDF forms**

On the Drupal page, users can fill out the form with their data. To submit the completed form, click the *Complete & Submit* button in the top editor panel.

Once submitted, the completed form will be sent to the site. Visitors can also download a copy to their device by opening the context menu in the top editor panel and selecting *Download as DOCX* or *Download as PDF*.

**Working with the filled forms**

In the *Manage –> Content –> ONLYOFFICE form –> Submitted forms* section, Drupal users can view completed forms, organized by template name. To view all responses for a specific template, simply select the form's template name.

## Installing ONLYOFFICE Docs

You will need an instance of ONLYOFFICE Docs (Document Server) that
is resolvable and connectable both from Drupal and any end clients.
ONLYOFFICE Document Server must also be able to POST to Drupal directly.

You can install free Community version of ONLYOFFICE Docs or scalable
Enterprise Edition.

To install **free Community version**, use [Docker](https://github.com/onlyoffice/Docker-DocumentServer) (recommended) or follow [these instructions](https://helpcenter.onlyoffice.com/installation/docs-community-install-ubuntu.aspx) for Debian, Ubuntu, or derivatives.

To install Enterprise Edition, follow the instructions [here](https://helpcenter.onlyoffice.com/docs/installation/enterprise).

Alternatively, you can opt for **ONLYOFFICE Docs Connect** which doesn't require downloading and installation. To get ONLYOFFICE Docs Connect, get started [here](https://www.onlyoffice.com/signup?referer=drupal).

**ONLYOFFICE Docs** packaged as Document Server:

* Community Edition 🆓 (`onlyoffice-documentserver` package)
* Enterprise Edition 🏢 (`onlyoffice-documentserver-ee` package)

The table below will help you to make the right choice.

| Pricing and licensing | Community Edition | Enterprise Edition |
| ------------- | ------------- | ------------- |
| | [Get it now](https://www.onlyoffice.com/download-community?utm_source=github&utm_medium=cpc&utm_campaign=GitHubDrupal#docs-community)  | [Start Free Trial](https://www.onlyoffice.com/download?utm_source=github&utm_medium=cpc&utm_campaign=GitHubDrupal#docs-enterprise)  |
| Cost  | FREE  | [Go to the pricing page](https://www.onlyoffice.com/docs-enterprise-prices?utm_source=github&utm_medium=cpc&utm_campaign=GitHubDrupal)  |
| Number of users | up to 20 recommended | As in chosen pricing plan |
| License | GNU AGPL v.3 | Proprietary |
| **Support** | **Community Edition** | **Enterprise Edition** |
| Documentation | [Help Center](https://helpcenter.onlyoffice.com/docs/installation/community) | [Help Center](https://helpcenter.onlyoffice.com/docs/installation/enterprise) |
| Standard support | [GitHub](https://github.com/ONLYOFFICE/DocumentServer/issues) or [Community](https://community.onlyoffice.com/) | 1 or 3 years support included |
| Premium support | [Contact us](mailto:sales@onlyoffice.com) | [Contact us](mailto:sales@onlyoffice.com) |
| **Services** | **Community Edition** | **Enterprise Edition** |
| Conversion Service                | + | + |
| Live Viewer                       | + | + |
| Document Builder Service          | - | - |
| Automation API                    | - | - |
| **Interface** | **Community Edition** | **Enterprise Edition** |
| Tabbed interface                  | + | + |
| Dark theme                        | + | + |
| 125%, 150%, 175%, 200% scaling    | + | + |
| White Label                       | - | - |
| Integrated test example (node.js) | + | + |
| Admin Panel                       | - | + |
| Mobile web editors                | - | +* |
| **Plugins & Macros** | **Community Edition** | **Enterprise Edition** |
| Plugins                           | + | + |
| Macros                            | + | + |
| **Collaborative capabilities** | **Community Edition** | **Enterprise Edition** |
| Two co-editing modes              | + | + |
| Comments                          | + | + |
| Built-in chat                     | + | + |
| Review and tracking changes       | + | + |
| Display modes of tracking changes | + | + |
| Version history                   | + | + |
| **Document Editor features** | **Community Edition** | **Enterprise Edition** |
| Font and paragraph formatting   | + | + |
| Object insertion                | + | + |
| Adding Content control          | + | + |
| Editing Content control         | + | + |
| Layout tools                    | + | + |
| Table of contents               | + | + |
| Navigation panel                | + | + |
| Mail Merge                      | + | + |
| Comparing documents             | + | + |
| Multipage View                  | + | + |
| **Spreadsheet Editor features** | **Community Edition** | **Enterprise Edition** |
| Font and paragraph formatting   | + | + |
| Object insertion                | + | + |
| Functions, formulas, equations  | + | + |
| Table templates                 | + | + |
| Pivot tables                    | + | + |
| Data validation                 | + | + |
| Conditional formatting          | + | + |
| Sparklines                      | + | + |
| Sheet Views                     | + | + |
| Solver                          | + | + |
| **Presentation Editor features** | **Community Edition** | **Enterprise Edition** |
| Font and paragraph formatting   | + | + |
| Object insertion                | + | + |
| Transitions                     | + | + |
| Animations                      | + | + |
| Presenter mode                  | + | + |
| Notes                           | + | + |
| Slide Master                    | + | + |
| **Form creator features** | **Community Edition** | **Enterprise Edition** |
| Adding form fields              | + | + |
| Form preview                    | + | + |
| Saving as PDF                   | + | + |
| Role-matching colors for fields | + | + |
| **PDF Editor features**      | **Community Edition** | **Enterprise Edition** |
| Text editing and co-editing                                | + | + |
| Work with pages (adding, deleting, rotating)               | + | + |
| Inserting objects (shapes, images, hyperlinks, etc.)       | + | + |
| Text annotations (highlight, underline, cross out, stamps) | + | + |
| Redact                          | + | + |
| Comments                        | + | + |
| Freehand drawings               | + | + |
| Form filling                    | + | + |
| | [Get it now](https://www.onlyoffice.com/download-community?utm_source=github&utm_medium=cpc&utm_campaign=GitHubDrupal#docs-community)  | [Start Free Trial](https://www.onlyoffice.com/download?utm_source=github&utm_medium=cpc&utm_campaign=GitHubDrupal#docs-enterprise)  |

\* If supported by DMS.

## Known issues

**Setting HTTPS via proxy** ([callback URL 308 error](https://www.drupal.org/project/onlyoffice/issues/3361341))

Drupal is designed in such a way that if you configure HTTPS via proxy, Drupal
will still replace links with *http*. Therefore, links to `callback` and
`fileUrl` are sent to the config in the http format. As a result, ONLYOFFICE
Document Server receives the *308 Permanent Redirect* response to the
callback request.

To fix it, adjust the Drupal settings in your `settings.php` file:

```
$settings['reverse_proxy'] = TRUE;
$settings['reverse_proxy_addresses'] = array($_SERVER['REMOTE_ADDR']);
```
## Need help? User Feedback and Support 💡

* **🐞 Found a bug?** Please report it by creating an [issue](https://github.com/ONLYOFFICE/onlyoffice-drupal/issues).
* **❓ Have a question?** Ask our community and developers on the [ONLYOFFICE Forum](https://community.onlyoffice.com).
* **👨‍💻 Need help for developers?** Check our [API documentation](https://api.onlyoffice.com).
