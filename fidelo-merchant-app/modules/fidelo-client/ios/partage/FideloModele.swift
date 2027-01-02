import PassKit
import SwiftUI

/* Une puce lue → un état à l'écran. */
@MainActor
final class FideloModele: ObservableObject {
  enum Etat {
    case attente                                    // rien lu : « approchez votre iPhone »
    case chargement
    case inscription(FideloCommerce, tap: String)
    case creation(FideloCommerce)                   // la carte se fabrique à l'écran
    case carte(FideloCarte)
    case cartes([FideloCarte])
    case info(titre: String, texte: String)
    case horsLigne
  }

  @Published var etat: Etat = .attente
  @Published var note = ""
  @Published var point = false
  @Published var erreur = ""
  @Published var pass: FideloPass?
  @Published var dansWallet: Set<String> = []
  @Published var walletOccupe = false
  @Published var formulaire = false                 // nouveau client : il a choisi « Ajouter ma carte »

  private var lien: URL?
  private var tour = 0          // une réponse en retard ne remplace jamais une lecture plus récente

  func ouvrir(_ url: URL) {
    if case .chargement = etat, url == lien { return }
    // adresse nue, sans badge (carte App Clip ouverte depuis un message ou l'App Store) : l'accueil
    guard FideloServeur.reconnait(url), url.query != nil || url.path.hasPrefix("/j/") else { accueil(); return }
    lien = url
    envoyer("ouvrir", ["u": url.absoluteString, "cartes": FideloWallet.toutes()])
  }

  /* Ouverture sans puce : les cartes déjà connues de ce téléphone. */
  func accueil() {
    lien = nil
    let l = FideloWallet.toutes()
    guard !l.isEmpty else { etat = .attente; return }
    envoyer("cartes", ["cartes": l])
  }

  func reessayer() { if let lien { ouvrir(lien) } else { accueil() } }

  /* Au retour dans l'écran : le commerçant vient peut-être d'ajouter un point. */
  func actualiser() {
    relire()
    guard case .carte(let c) = etat else { return }
    let t = tour
    Task {
      guard let n = try? await FideloServeur.demander("carte", ["c": c.client.carte]).carte, t == tour else { return }
      withAnimation { etat = .carte(n) }
    }
  }

  func inscrire(_ shop: FideloCommerce, tap: String, prenom: String, nom: String, tel: String) {
    erreur = ""
    tour += 1; let t = tour
    withAnimation(.easeInOut(duration: 0.35)) { etat = .creation(shop) }
    Task {
      let debut = Date()
      var r: FideloReponse?
      do { r = try await FideloServeur.demander("rejoindre", ["s": shop.s, "tap": tap, "prenom": prenom, "nom": nom, "tel": tel]) } catch {}
      // l'animation se termine toujours : une carte qui apparaît en un éclair semble fausse
      let reste = 1.6 - Date().timeIntervalSince(debut)
      if reste > 0 { try? await Task.sleep(nanoseconds: UInt64(reste * 1_000_000_000)) }
      guard t == tour else { return }
      if let r, r.ok {
        appliquer(r)
        if let c = r.carte { proposerWallet(c, t) }
        return
      }
      erreur = r?.message ?? "Pas de connexion. Vérifiez votre réseau, puis réessayez."
      withAnimation { etat = .inscription(shop, tap: tap) }
    }
  }

  func montrer(_ c: FideloCarte) { note = ""; point = false; withAnimation { etat = .carte(c) } }

  /* Carte tout juste créée : Apple Wallet est proposé sans chercher le bouton. */
  private func proposerWallet(_ c: FideloCarte, _ t: Int) {
    guard !c.wallet.isEmpty, !dansWallet.contains(c.client.carte) else { return }
    Task {
      try? await Task.sleep(nanoseconds: 900_000_000)      // le temps de voir sa carte
      guard t == tour, pass == nil, case .carte = etat else { return }
      ajouterAuWallet(c)
    }
  }

  func ajouterAuWallet(_ c: FideloCarte) {
    guard !walletOccupe else { return }
    walletOccupe = true
    Task {
      do { pass = FideloPass(pass: try await FideloWallet.telecharger(c.wallet)) }
      catch { note = "Ajout à Apple Wallet impossible pour le moment. Réessayez." }
      walletOccupe = false
    }
  }
  /* Feuille de Wallet refermée : ajoutée ou annulée ? On regarde, on ne suppose pas. */
  func walletFerme(_ p: PKPass) {
    pass = nil
    if PKPassLibrary().containsPass(p) { dansWallet.insert(p.serialNumber) }
  }

  func avis(_ c: FideloCarte) { Task { _ = try? await FideloServeur.signaler(avis: c.client.carte) } }

  /* Nouveau client, pas encore de carte : compté pour le commerce seulement. */
  func avis(_ s: FideloCommerce) { Task { _ = try? await FideloServeur.demander("avis", ["s": s.s]) } }

  private func relire() { dansWallet.formUnion(FideloWallet.rangees()) }

  private func envoyer(_ action: String, _ champs: [String: String]) {
    tour += 1; let t = tour
    note = ""; point = false; erreur = ""; formulaire = false; relire()
    withAnimation { etat = .chargement }
    Task {
      do {
        let r = try await FideloServeur.demander(action, champs)
        if t == tour { appliquer(r) }
      } catch { if t == tour { withAnimation { etat = .horsLigne } } }
    }
  }

  private func appliquer(_ r: FideloReponse) {
    note = r.note ?? ""; point = r.point ?? false
    withAnimation(.spring(response: 0.5, dampingFraction: 0.85)) {
      if let c = r.carte {
        FideloWallet.garder(c.client.carte)
        etat = .carte(c)
      } else if r.etat == "inscription", let s = r.shop {
        etat = .inscription(s, tap: r.tap ?? "")
      } else if let l = r.cartes {
        etat = l.isEmpty ? .attente : .cartes(l)
      } else {
        etat = .info(titre: r.titre ?? "Fidelo", texte: r.note ?? r.message ?? "Réessayez dans un instant.")
      }
    }
    if point { UINotificationFeedbackGenerator().notificationOccurred(.success) }
  }
}

struct FideloPass: Identifiable { let pass: PKPass; var id: String { pass.serialNumber } }

extension FideloServeur {
  /* Compteur « avis Google » du bilan du commerçant, comme sur la carte web. */
  static func signaler(avis carte: String) async throws {
    var r = URLRequest(url: URL(string: "https://\(hote)/carte.php")!)
    r.httpMethod = "POST"
    r.setValue("application/x-www-form-urlencoded", forHTTPHeaderField: "Content-Type")
    r.httpBody = "a=avis&c=\(carte)".data(using: .utf8)
    _ = try await URLSession.shared.data(for: r)
  }
}
