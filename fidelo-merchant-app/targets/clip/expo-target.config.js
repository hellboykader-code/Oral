/* App Clip Fidelo. Ce fichier est lu à chaque « expo prebuild » (EAS compris).
   Il prépare aussi le dossier de la cible : les écrans communs avec l'application,
   les polices, et Info.plist (Apple refuse un App Clip dont le numéro de version
   diffère de celui de l'application). Ces copies ne sont pas dans git. */
/* global __dirname */
const fs = require('fs');
const path = require('path');

const copier = (de, vers) => {
  fs.rmSync(vers, { recursive: true, force: true });
  fs.cpSync(de, vers, { recursive: true });
};

/** @type {import('@bacons/apple-targets/app.plugin').ConfigFunction} */
module.exports = (config) => {
  const app = path.join(__dirname, '../..');
  copier(path.join(app, 'modules/fidelo-client/ios/partage'), path.join(__dirname, 'partage'));
  const polices = path.join(__dirname, 'polices');
  fs.mkdirSync(polices, { recursive: true });
  for (const p of ['400Regular', '500Medium', '600SemiBold', '700Bold'])
    fs.copyFileSync(path.join(app, `node_modules/@expo-google-fonts/outfit/${p}/Outfit_${p}.ttf`), path.join(polices, `Outfit_${p}.ttf`));
  fs.writeFileSync(
    path.join(__dirname, 'Info.plist'),
    `<?xml version="1.0" encoding="UTF-8"?>
<!DOCTYPE plist PUBLIC "-//Apple//DTD PLIST 1.0//EN" "http://www.apple.com/DTDs/PropertyList-1.0.dtd">
<plist version="1.0"><dict>
<key>CFBundleName</key><string>$(PRODUCT_NAME)</string>
<key>CFBundleDisplayName</key><string>Fidelo</string>
<key>CFBundleIdentifier</key><string>$(PRODUCT_BUNDLE_IDENTIFIER)</string>
<key>CFBundleExecutable</key><string>$(EXECUTABLE_NAME)</string>
<key>CFBundlePackageType</key><string>$(PRODUCT_BUNDLE_PACKAGE_TYPE)</string>
<key>CFBundleShortVersionString</key><string>${config.version}</string>
<key>CFBundleVersion</key><string>$(CURRENT_PROJECT_VERSION)</string>
<key>CFBundleDevelopmentRegion</key><string>fr</string>
<key>CFBundleLocalizations</key><array><string>fr</string></array>
<key>ITSAppUsesNonExemptEncryption</key><false/>
<key>NSAppClip</key><dict>
<key>NSAppClipRequestEphemeralUserNotification</key><false/>
<key>NSAppClipRequestLocationConfirmation</key><false/>
</dict>
<key>UILaunchScreen</key><dict><key>UIColorName</key><string>FondClip</string></dict>
<key>UIUserInterfaceStyle</key><string>Dark</string>
<key>UIRequiredDeviceCapabilities</key><array><string>arm64</string></array>
<key>UISupportedInterfaceOrientations</key><array><string>UIInterfaceOrientationPortrait</string></array>
</dict></plist>
`
  );
  return {
    type: 'clip',
    name: 'FideloClip',
    displayName: 'Fidelo',
    bundleIdentifier: '.Clip',
    icon: '../../assets/icon.png',
    deploymentTarget: '16.4',
    exportJs: false,                       // natif : aucun React Native dans l'App Clip
    frameworks: ['SwiftUI', 'PassKit'],
    colors: { $accent: '#00d64f', FondClip: '#000000' },
    entitlements: {
      'com.apple.developer.associated-domains': config.ios.associatedDomains,
      // Pas de droit Wallet ici : Apple le refuse pour un identifiant d'App Clip (essai du 02/01/2027).
      // Ajouter une carte au Wallet marche sans lui ; seule la lecture des cartes déjà rangées en dépend.
    },
  };
};
