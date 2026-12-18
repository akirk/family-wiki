# Releasing family-wiki

## One-time setup

Configure `SVN_USERNAME` and `SVN_PASSWORD` in the repository's `production`
environment or repository Actions secrets. The WordPress.org account must have
commit access to `family-wiki`. Environment protection rules may require approval.

- [Deployment workflow](https://github.com/akirk/family-wiki/actions/workflows/deploy.yml)
- [Create a GitHub release](https://github.com/akirk/family-wiki/releases/new)
- [Environment settings](https://github.com/akirk/family-wiki/settings/environments)

## Prepare main

1. Merge the changes intended for this release into `main`.
2. Choose a new version that has not already been released. Update all of:
   - Plugin header `Version` in `family-wiki.php`.
   - Runtime constant `App::VERSION in src/App.php`.
   - `Stable tag` and the matching changelog heading in `README.md`.
3. Describe the user-facing changes in that changelog and merge the release
   preparation into `main`. Run the repository's relevant tests and
   `php scripts/check-release-version.php` from the repository root.

## Preview the WordPress.org deployment

1. Open the deployment workflow under Actions and click **Run workflow**.
2. Select **main**, leave **dry-run** checked, and start the run.
3. Approve the production environment if prompted. Wait for success and review
   the build and proposed SVN changes: additions, deletions, dependencies and
   listing assets. A dry run does not publish to WordPress.org.
4. Record the run's commit SHA. Avoid merging further changes before tagging.
   If `main` changes, repeat the dry run for the new commit.

## Create the tag and release

1. Open **Releases → Draft a new release**.
2. Choose a new tag equal to the version, for example `1.2.0`, without a `v`
   prefix. Select **main** as the target and choose **Create new tag on publish**.
3. Enter a title such as `Release 1.2.0`. Click **Generate release notes**, then
   review the generated changes against the README changelog. Remove noise and
   check the previous tag used for comparison.
4. Save as a draft if more review is needed. A draft does not deploy. When ready,
   confirm `main` still points to the dry-run commit and publish a stable release
   with **Set as a pre-release** unchecked.
5. Publishing creates the Git tag and triggers the deployment workflow. The
   workflow builds the tagged source and commits the plugin and listing assets
   to WordPress.org SVN, including the version tag. Do not separately run local
   `svn ci`, `svn cp`, or create another Git tag for the same release.

## Verify and recover

Wait for the deployment run to succeed, approving the environment if needed.
Check the WordPress.org listing, version, changelog, and downloadable ZIP. Confirm
that the expected files and production dependencies are present.

If a run fails, inspect the logs and remote Git/SVN tags before retrying. Do not
move a published tag or overwrite an existing SVN release. If a code correction
is needed after publication, prepare a new version. A failed deployment may have
partially committed to SVN; resolve that state before attempting another release.

## Packaging notes

The workflow uses `git archive` and `.gitattributes` export exclusions, with
listing assets supplied from `.wordpress-org`. `RELEASING.md` is excluded from
the shipped archive.

The workflow installs production Composer dependencies with `--no-dev`.
`blueprint.json` remains excluded by the existing archive rules.
