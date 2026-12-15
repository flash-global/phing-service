# Upgrading from 4.* to 5.0

Version 5 runs on PHP 8.1 to 8.6 with Phing 3. Version 4 stays available for projects still on PHP 7.

## Requirements
- PHP >= 8.1 (lowest version supported by Phing 3.1)
- `phing/phing` ^3.1 (was 2.*)
- `pear/versioncontrol_git` is no longer required : the package is abandoned and the shared targets call the
  `git` binary directly. A project which uses the Phing `<git*>` tasks in its own build file has to require
  what those tasks need itself.

## What changes for a project
The targets keep their names and their behaviour. Nothing has to change in a `phing.xml` which only imports
`setup-system.xml` and declares `setup-system` / `local-setup-system`.

The project's own build files have to be valid for Phing 3. The points we had to fix in this package are the
ones most likely to be found in a project too :
- `<exec command="...">` no longer exists, use `executable` and nested `<arg>` :
  ```xml
  <exec executable="npm" dir="front">
      <arg value="install" />
  </exec>
  ```
- `<propertyprompt>` no longer exists, use `<input propertyName="..." message="..." defaultValue="..." />`.
- `<foreach>` no longer passes the properties of the caller to the called target by default, add
  `inheritall="true"` when the target needs them.
- Custom tasks, loggers and listeners are namespaced (`Phing\Listener\DefaultLogger` and so on).
- Values such as `true` / `false` read from a property file are kept as text and are no longer converted.

The complete list is in the [Phing upgrade guide](https://github.com/phingofficial/phing/blob/main/UPGRADING.md).

## Other changes
- `connect-key-generate` always creates the directory of the key file before writing it.
- `help` lists the targets of the current build file instead of looking for a `build.xml`.
- `init-project` : the generated `phing.xml` no longer depends on a `setup-node-config` target which does not
  exist, and the generated `settings_local.ini` uses the `qaPattern` / `qaUrlPattern` keys read by
  `setup-acceptance` (they were written `qaPatern` / `qaUrlPatern`).
- `git-clone` no longer runs `pear install VersionControl_Git-alpha`.
- `composer.lock` is no longer versioned, so that the tests resolve the dependencies of each PHP version.
