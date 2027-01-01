#!/bin/sh
# Aperçu des écrans sur un Mac sans Xcode (outils de ligne de commande seulement).
# sh apercu.sh <dossier partage> <dossier de sortie, avec les 4 polices Outfit .ttf>
set -e
SDK=$(xcrun --show-sdk-path); ICI=$(cd "$(dirname "$0")" && pwd); P=$(cd "$1" && pwd); S=$(cd "$2" && pwd)
A="$S/Apercu.app/Contents"; mkdir -p "$A/MacOS"
cat > "$A/Info.plist" <<'X'
<?xml version="1.0" encoding="UTF-8"?>
<plist version="1.0"><dict>
<key>CFBundleIdentifier</key><string>site.fidelo.apercu</string><key>CFBundleName</key><string>Apercu</string>
<key>CFBundleExecutable</key><string>Apercu</string><key>CFBundlePackageType</key><string>APPL</string>
<key>CFBundleShortVersionString</key><string>1.0</string><key>CFBundleVersion</key><string>1</string>
<key>LSMinimumSystemVersion</key><string>14.0</string><key>CFBundleDevelopmentRegion</key><string>fr</string>
<key>UIDeviceFamily</key><array><integer>6</integer></array>
<key>UIApplicationSceneManifest</key><dict><key>UIApplicationSupportsMultipleScenes</key><false/>
<key>UISceneConfigurations</key><dict><key>UIWindowSceneSessionRoleApplication</key><array><dict>
<key>UISceneConfigurationName</key><string>d</string><key>UISceneDelegateClassName</key><string>Apercu.Scene</string>
</dict></array></dict></dict></dict></plist>
X
xcrun swiftc -parse-as-library -module-name Apercu -swift-version 5 -target arm64-apple-ios17.0-macabi -sdk "$SDK" \
  -Fsystem "$SDK/System/iOSSupport/System/Library/Frameworks" -I "$SDK/System/iOSSupport/usr/lib/swift" -L "$SDK/System/iOSSupport/usr/lib/swift" \
  "$P"/*.swift "$ICI/Apercu.swift" -o "$A/MacOS/Apercu"
codesign -s - -f "$S/Apercu.app"
"$A/MacOS/Apercu" "$S" & X=$!
( sleep 50; kill $X 2>/dev/null ) &
wait $X || true
ls -la "$S"/*.png
