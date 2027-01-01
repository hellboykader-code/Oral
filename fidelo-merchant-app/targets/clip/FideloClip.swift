import CoreText
import SwiftUI

/* App Clip Fidelo : une puce NFC ou un QR de comptoir, et la carte du client
   s'ouvre sans navigateur ni installation. Tout l'écran est dans « partage ». */
@main
struct FideloClip: App {
  @StateObject private var modele = FideloModele()
  init() {
    for f in Bundle.main.urls(forResourcesWithExtension: "ttf", subdirectory: nil) ?? [] {
      CTFontManagerRegisterFontsForURL(f as CFURL, .process, nil)
    }
  }
  var body: some Scene {
    WindowGroup {
      FideloEspaceClient(modele: modele)
        .onContinueUserActivity(NSUserActivityTypeBrowsingWeb) { a in
          if let u = a.webpageURL { modele.ouvrir(u) }
        }
        .task {
          // aucune adresse reçue (ouverture depuis la bibliothèque d'apps) : ses cartes
          try? await Task.sleep(nanoseconds: 400_000_000)
          if case .attente = modele.etat { modele.accueil() }
        }
    }
  }
}
