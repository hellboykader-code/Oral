import ExpoModulesCore
import SwiftUI

/* L'espace client dans l'application complète. Une fois l'app installée, iOS lui
   envoie toutes les puces à la place de l'App Clip : même écran, même code. */
public class FideloClientModule: Module {
  private weak var ecran: UIViewController?
  private weak var modele: FideloModele?

  public func definition() -> ModuleDefinition {
    Name("FideloClient")

    AsyncFunction("ouvrir") { (adresse: String?) in
      MainActor.assumeIsolated { self.ouvrir(adresse.flatMap(URL.init(string:))) }
    }.runOnQueue(.main)
  }

  @MainActor
  private func ouvrir(_ url: URL?) {
    let m: FideloModele
    if let modele, ecran?.presentingViewController != nil { m = modele } else {
      guard let parent = appContext?.utilities?.currentViewController() else { return }
      m = FideloModele()
      let h = UIHostingController(rootView: FideloEspaceClient(modele: m, fermer: { [weak self] in self?.ecran?.dismiss(animated: true) }))
      h.modalPresentationStyle = .fullScreen
      parent.present(h, animated: true)
      ecran = h
      modele = m
    }
    if let url { m.ouvrir(url) } else { m.accueil() }
  }
}
