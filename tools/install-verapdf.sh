#!/bin/sh
# Installs veraPDF, a development tool for checking PDF/A output, into the given folder.
# Needs Java, curl and unzip. veraPDF is GPL-3.0+ or MPL-2.0; it is only run, never part of Papyrus.
#
#   tools/install-verapdf.sh /path/to/folder && PAPYRUS_VERAPDF=/path/to/folder/verapdf vendor/bin/phpunit
set -eu

version=1.30.4
sha256=04415ef3f149526a3048b9889723e81320ddf013bd891bcc7f0f297f3eadcc23
mkdir -p "$1"
target=$(cd "$1" && pwd)
work=$(mktemp -d)
trap 'rm -rf "$work"' EXIT

curl -fsSL -o "$work/verapdf.zip" "https://software.verapdf.org/releases/1.30/verapdf-greenfield-$version-installer.zip"
echo "$sha256  $work/verapdf.zip" | sha256sum -c -
unzip -q "$work/verapdf.zip" -d "$work"

# The answers to the installer's questions.
{
    echo '<?xml version="1.0" encoding="UTF-8" standalone="no"?>'
    echo '<AutomatedInstallation langpack="eng">'
    echo '<com.izforge.izpack.panels.htmlhello.HTMLHelloPanel id="welcome"/>'
    echo '<com.izforge.izpack.panels.target.TargetPanel id="install_dir">'
    echo "<installpath>$target</installpath>"
    echo '</com.izforge.izpack.panels.target.TargetPanel>'
    echo '<com.izforge.izpack.panels.packs.PacksPanel id="sdk_pack_select">'
    echo '<pack index="0" name="veraPDF GUI" selected="true"/>'
    echo '<pack index="1" name="veraPDF Batch files" selected="true"/>'
    echo '<pack index="2" name="veraPDF Validation model" selected="true"/>'
    echo '<pack index="3" name="veraPDF Documentation" selected="false"/>'
    echo '<pack index="4" name="veraPDF Sample Plugins" selected="false"/>'
    echo '</com.izforge.izpack.panels.packs.PacksPanel>'
    echo '<com.izforge.izpack.panels.install.InstallPanel id="install"/>'
    echo '<com.izforge.izpack.panels.finish.FinishPanel id="finish"/>'
    echo '</AutomatedInstallation>'
} > "$work/answers.xml"
cd "$work"/verapdf-greenfield-*
./verapdf-install "$work/answers.xml"
