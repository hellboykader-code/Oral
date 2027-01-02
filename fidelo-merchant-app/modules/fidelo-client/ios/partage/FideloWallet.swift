import PassKit
import SwiftUI

/* Les cartes Fidelo de cet iPhone. L'App Clip ne voit pas les cookies de Safari :
   la carte rangée dans Wallet fait reconnaître un client déjà inscrit, dans l'application
   complète seulement (Apple refuse ce droit à l'App Clip : la liste y est vide). Dans
   l'App Clip, ce sont le même nom et le même téléphone qui rendent la carte existante. */
enum FideloWallet {
  private static let prefixe = "pass.site.fidelo"
  private static let cle = "fidelo.cartes"

  static func rangees() -> [String] {
    guard PKPassLibrary.isPassLibraryAvailable() else { return [] }
    return PKPassLibrary().passes().filter { $0.passTypeIdentifier.hasPrefix(prefixe) }.map(\.serialNumber)
  }
  static var gardees: [String] { UserDefaults.standard.stringArray(forKey: cle) ?? [] }

  /* La plus récente d'abord, comme le cookie du site. 20 au plus. */
  static func garder(_ carte: String) {
    UserDefaults.standard.set(Array(([carte] + gardees.filter { $0 != carte }).prefix(20)), forKey: cle)
  }
  static func oublier(_ carte: String) {
    UserDefaults.standard.set(gardees.filter { $0 != carte }, forKey: cle)
  }
  static func toutes() -> String {
    var vu = Set<String>()
    return (gardees + rangees()).filter { vu.insert($0).inserted }.prefix(20).joined(separator: ".")
  }

  static func telecharger(_ adresse: String) async throws -> PKPass {
    guard let u = URL(string: adresse) else { throw URLError(.badURL) }
    let (d, r) = try await URLSession.shared.data(from: u)
    guard (r as? HTTPURLResponse)?.statusCode == 200 else { throw URLError(.badServerResponse) }
    return try PKPass(data: d)
  }
}

/* Bouton officiel « Ajouter à Apple Wallet » : Apple interdit d'en dessiner un autre. */
struct FideloBoutonWallet: UIViewRepresentable {
  let action: () -> Void
  func makeCoordinator() -> Relais { Relais(action) }
  func makeUIView(context: Context) -> PKAddPassButton {
    let b = PKAddPassButton(addPassButtonStyle: .blackOutline)
    b.addTarget(context.coordinator, action: #selector(Relais.appui), for: .touchUpInside)
    return b
  }
  func updateUIView(_ b: PKAddPassButton, context: Context) { context.coordinator.action = action }

  final class Relais: NSObject {
    var action: () -> Void
    init(_ a: @escaping () -> Void) { action = a }
    @objc func appui() { action() }
  }
}

struct FideloAjoutWallet: UIViewControllerRepresentable {
  let pass: PKPass
  let fini: () -> Void
  func makeCoordinator() -> Relais { Relais(fini) }
  func makeUIViewController(context: Context) -> UIViewController {
    guard let v = PKAddPassesViewController(pass: pass) else {
      DispatchQueue.main.async(execute: fini)
      return UIViewController()
    }
    v.delegate = context.coordinator
    return v
  }
  func updateUIViewController(_ v: UIViewController, context: Context) {}

  final class Relais: NSObject, PKAddPassesViewControllerDelegate {
    let fini: () -> Void
    init(_ f: @escaping () -> Void) { fini = f }
    func addPassesViewControllerDidFinish(_ controller: PKAddPassesViewController) { fini() }
  }
}
