import Foundation

/* Fidelo, côté client : ce que le serveur répond (fidelo/clip.php).
   Ce dossier « partage » est compilé DEUX fois : dans l'application complète
   (module fidelo-client) et dans l'App Clip. Apple exige les mêmes fonctions
   des deux côtés : un seul code, donc jamais d'écart. */

struct FideloCadeau: Decodable, Hashable { let pts: Int; let t: String }

struct FideloCommerce: Decodable {
  let id, nom, type, logo, photo, c1, c2, s, menu, avis: String
  let cadeaux: [FideloCadeau]
  let bonus: Int
}

struct FideloPorteur: Decodable {
  let nom, carte, qr, message: String
  let points, visites: Int
}

struct FideloCarte: Decodable, Identifiable {
  let shop: FideloCommerce
  let client: FideloPorteur
  let wallet: String
  var id: String { client.carte }

  var prochain: FideloCadeau? { shop.cadeaux.first { $0.pts > client.points } }
  var disponible: FideloCadeau? { shop.cadeaux.last { $0.pts <= client.points } }
}

struct FideloReponse: Decodable {
  let ok: Bool
  let etat, titre, note, message, tap, accueil, wallet: String?
  let point: Bool?
  let shop: FideloCommerce?
  let client: FideloPorteur?
  let cartes: [FideloCarte]?

  var carte: FideloCarte? {
    guard let shop, let client else { return nil }
    return FideloCarte(shop: shop, client: client, wallet: wallet ?? "")
  }
}

enum FideloServeur {
  static let hote = "fidelo.site"

  /* L'adresse lue sur la puce ou le QR nous concerne-t-elle ? */
  static func reconnait(_ url: URL) -> Bool {
    guard url.host?.lowercased() == hote else { return false }
    let p = url.path
    return ["/badge.php", "/rejoindre.php", "/carte.php"].contains(p) || p.hasPrefix("/j/")
  }

  static func demander(_ action: String, _ champs: [String: String]) async throws -> FideloReponse {
    var r = URLRequest(url: URL(string: "https://\(hote)/clip.php")!, timeoutInterval: 15)
    r.httpMethod = "POST"
    r.setValue("application/x-www-form-urlencoded; charset=utf-8", forHTTPHeaderField: "Content-Type")
    // l'adresse de la puce doit arriver intacte : tout est encodé, même « + », « & » et « = »
    let sur = CharacterSet(charactersIn: "ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789-._~")
    r.httpBody = champs.merging(["a": action]) { $1 }
      .map { "\($0.key)=\($0.value.addingPercentEncoding(withAllowedCharacters: sur) ?? "")" }
      .joined(separator: "&").data(using: .utf8)
    let (d, _) = try await URLSession.shared.data(for: r)
    return try JSONDecoder().decode(FideloReponse.self, from: d)
  }
}
