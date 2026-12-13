# Security Policy

## Reporting a Vulnerability

Please report security issues to **[security@b13.com](mailto:security@b13.com)**,
not to the public issue tracker and not through any other public channel.

Helpful in a report:

- The extension version and the TYPO3 version
- What an attacker can do, and what access they need to do it
- Steps to reproduce, or a proof of concept
- Whether the issue is already public anywhere

If you would like to encrypt your report, ask us for a key first.

## What to Expect

We read every report and reply to it. You will hear back from us with an
assessment of the finding, and we agree a disclosure date with you before
anything is published.

We do not publish fixed response times. We would rather answer you quickly than
name a deadline we might miss—if a date matters for your own disclosure
process, say so in your report and we will agree one with you.

We publish a fix before we describe the issue, and we credit reporters who want
to be credited.

## Supported Versions

Security fixes go into the current minor release of each supported major
version. There are no backports to majors that have reached their end of
support. The TYPO3 versions the extension supports are declared in
`composer.json`.

## Data This Extension Handles

Worth knowing when you assess the impact of a finding:

- **No personal data.** The extension stores one short text value per content
  element: the anchor an editor entered.
- **The value ends up in HTML attributes and URLs.** It is cleaned on save to
  lowercase letters, digits, "-" and "_", and Fluid escapes it on output. A way
  to store or render anything else through the anchor field (markup, quotes,
  a `javascript:` fragment) is a finding worth reporting.
- **Duplicate warnings are computed in the backend after saving**, from content
  elements on the same page. They show header and uid of the other element to
  the editor who saved, and only for pages that editor could already save to.
- **Link rewriting runs in the frontend** and reads only visible content
  elements, with the same language and workspace rules as the page itself.

## Scope

In scope: the code in this repository.

Out of scope: vulnerabilities in TYPO3 core (report those to the
[TYPO3 Security Team](https://typo3.org/help/security-advisories)) or in a
third-party extension.
