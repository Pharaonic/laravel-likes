---
name: Likes

action:
  label: View on Packagist
  href: "{package.packagistUrl}"

views: components.packages

breadcrumbs:
  - label: Home
    href: route:home
  - label: Packages
    href: route:packages.index
  - label: "{technology.name} Packages"
    href: "url:/packages/{technology.slug}"
  - label: "{package.name}"

card:
  topic: database
  icon: star
  tags: likes like unlike toggle favorites eloquent polymorphic morph users posts comments uuid ulid soft deletes events unique index ai-ready laravel-boost
  description: "Let any Eloquent model like any other: like, unlike and toggle with results that say what changed, a unique index that keeps each pair to one row, and native relations for counts and eager loading."

seo:
  title: "{package.fullName} - Polymorphic Likes for Eloquent Models"
  description: "{package.name} adds likes between any two Laravel Eloquent models: like, unlike and toggle, database-enforced uniqueness, withCount and eager loading, UUID and ULID keys."
  keywords: laravel likes, laravel like package, eloquent likes, laravel polymorphic likes, laravel like unlike toggle, laravel likeable, laravel liker, laravel likes count, laravel favorites, laravel morph likes, laravel boost, ai ready
  author: Pharaonic
  images:
    - "{package.cover}"
  openGraph:
    type: website
    siteName: Pharaonic
  twitter:
    card: summary_large_image

schema:
  "@type": SoftwareSourceCode
  name: "{package.name}"
  description: "{package.name} is a Laravel package that lets any Eloquent model like any other, with a unique index per pair, explicit changed-state results, native relations, and cleanup when a model is deleted."
  keywords: laravel, eloquent, likes, polymorphic relations, uuid, ulid, soft deletes, events
  image: "{package.cover}"
  codeRepository: "{package.githubUrl}"
  programmingLanguage: PHP
  runtimePlatform: "{technology.name}"
  version: "{package.version}"
  datePublished: "{package.publishedAt}"
  dateModified: "{package.updatedAt}"
  license: "https://opensource.org/licenses/{package.license}"
  isAccessibleForFree: true
  sameAs:
    - "{package.githubUrl}"
    - "{package.packagistUrl}"
  author:
    "@id": url:/#organization
  publisher:
    "@id": url:/#organization
  interactionStatistic:
    "@type": InteractionCounter
    interactionType: https://schema.org/DownloadAction
    userInteractionCount: "{package.downloads}"
---
