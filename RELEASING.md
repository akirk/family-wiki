# Releasing

Publish a stable GitHub release with a tag matching the plugin version and
README stable tag exactly (no `v` prefix). Include a matching changelog heading.
The deployment workflow builds the tagged source and publishes the plugin,
WordPress.org listing assets, and SVN version tag. Do not also commit/tag SVN locally.

Configure `SVN_USERNAME` and `SVN_PASSWORD` in the GitHub `production` environment
(or repository secrets). The account needs WordPress.org commit access.
Environment protection rules may require approval before deployment.

Run Deploy to WordPress.org manually with the default dry-run enabled to preview
the SVN diff before publishing. Select the intended release branch or tag.
Prereleases and draft releases do not deploy; publishing a stable release does.
Review Actions for successful deployment after publishing.

Production Composer dependencies are installed in the archive with `--no-dev`.
